// 会話モード。サンエー版の会話(chat.js)を、オンデマンドの質問に置き換えたもの。
// 答えの配列だけを保存し、次の質問は答えから組み立てる。金額はここでは作らない(単価は見積書側が実績から引く)。
// 打った言葉の解釈は interpret.js。画面側(sheet.html)の model / OD / render / lookup を使う。
(() => {
  const KEY = "odChat:v2:" + model.pid;   // 会話は案ごと。質問の順番を変えたら版を上げる
  const state = JSON.parse(sessionStorage.getItem(KEY) || "null") || { open: false, answers: [], snaps: [] };
  const store = () => sessionStorage.setItem(KEY, JSON.stringify(state));
  let past = [], pastKey = null;
  let found = null;          // 過去の案件を言葉で絞り込んだ結果 {word, list}
  const aliases = { words: {}, learned: {} };
  let asked = null;          // 打った言葉への返事 {text, message, options}
  let chosen = new Set();    // 複数選択で選んでいる項目
  let chosenFor = null;      // chosen がどの質問のものか

  const COLOR_SETS = [["4c／4c", 4, 4], ["4c／0c", 4, 0], ["4c／1c", 4, 1], ["1c／1c", 1, 1], ["1c／0c", 1, 0]];
  const SKIP = null;
  const opt = (label, value = label, note = "") => ({ label, value, note });
  const nums = (list, suffix = "") => list.map(n => opt(n.toLocaleString("ja-JP") + suffix, n));
  const percent = p => `過去の${p < 0.01 ? "1割未満" : Math.round(p * 100) + "%"}`;
  const value = id => state.answers.find(a => a.id === id)?.v;
  const head = key => v => { model[key] = v || ""; if (key === "client") lookup(); return ["head"]; };
  const pastLabel = x => `${x.date} ${x.title}`;
  const pastOption = x => opt(pastLabel(x), x.id, `${x.match ? "案件名が近い / " : ""}当時の合計 ${comma(x.total)}円 / ${x.rows}行`);
  const uniq = list => [...new Set(list.filter(Boolean))];
  // いま入っている内容。「そのまま」と「飛ばす」は、これを答えにして見積書を変えない
  const kept = (v, text) => ({ v, label: `そのまま(${text})` });
  const field = key => () => model[key] ? kept(model[key], model[key]) : null;
  const keptList = (names, text = names) => names.length ? kept(names, text.join("、")) : null;
  const keptText = list => list.length ? kept("keep", list.join("・")) : null;
  const rowsNamed = (sec, name) => (model[sec] || []).map((r, i) => [r, i]).filter(([r]) => r.name === name);

  // 過去の仕事を元にする: 区分と行を、その仕事の内容に置き換える
  async function applyBase(id) {
    if (!id) return [];
    const past = await (await fetch("api/past/" + id)).json();
    for (const k of secKeys(model)) delete model[k];
    Object.assign(model, draftRows(past));
    model.title ||= past.title;
    model.notice = draftNotice(past) + "(押すと消えます)";
    return ["head"];
  }

  // 区分: 選んだ区分の欄を足し、外した区分の欄は消す
  function applyCats(labels) {
    const keys = labels.map(secKey);
    for (const k of secKeys(model)) if (!keys.includes(k)) delete model[k];
    for (const k of keys) model[k] ||= [{}];
    if (!keys.length) model[BLANK] = [{}];
    return keys.map(k => [k, 0]);
  }

  // 区分の項目: 選んだ項目の行は残し、増えた項目は行を足し、外した項目の行は消す
  function applyItems(sec, names) {
    const kept = (model[sec] || []).filter(r => r.name && names.includes(r.name));
    const added = names.filter(n => !kept.some(r => r.name === n)).map(name => { const r = { name }; fillWork(r); return r; });
    const rows = [...kept, ...added];
    model[sec] = rows.length ? rows : [{}];
    return rows.map((_, i) => [sec, i]);
  }

  // 項目の続きの欄(判型・部品名・仕様)。選べるものがある欄だけ聞く
  function followSteps(sec, name) {
    const rows = () => rowsNamed(sec, name);
    const fields = [];
    const sizes = uniq(OD.works.filter(w => w[0] === name).map(w => w[1])).filter(x => x !== "-");
    if (showsSize(sec) && sizes.length > 1) fields.push(["size", "判型", () => sizes]);
    if (sec.includes("出力") && (OD.parts[name] || []).length) fields.push(["part", "部品名", () => OD.parts[name]]);
    if (specLabel(sec, name)) fields.push(["spec", specLabel(sec, name), () => hints.specs[name] || []]);
    return fields.map(([key, label, choices]) => {
      const now = () => uniq(rows().map(([r]) => r[key])).filter(x => x !== "-");
      const free = key !== "size";
      return { id: `${key}:${sec}:${name}`, kind: "item", free, title: `${name}の${label}`, q: `${name}の${label}は？`,
        help: key === "spec" ? "この得意先の過去の内容を出しています。なければ打ってください。" : "",
        now: () => keptText(now()),
        options: () => choices().slice(0, 8).map(x => opt(x)),
        more: choices,
        apply: v => rows().map(([r, i]) => {
          if (v) r[key] = String(v);
          return [sec, i];
        }) };
    });
  }

  // ---- 質問の一覧(答えに応じて組み立てる) ----
  // kind は打った言葉の解釈のしかた
  function steps() {
    const list = [
      { id: "client", kind: "client", free: true, title: "得意先", q: "得意先はどちらですか？", help: "打ち始めると候補が出ます。下から選ぶこともできます。",
        suggest: () => OD.clients, options: () => OD.clients.slice(0, 6).map(x => opt(x)), more: () => OD.clients, now: field("client"), apply: head("client") },
    ];
    if (value("client") && (past.length || state.answers.some(a => a.id === "base"))) {
      const same = past.some(x => x.match);
      const shown = () => found ? found.list : past;
      list.push({ id: "base", kind: "base", title: "過去の案件", q: "過去の案件を参考にしますか？",
        help: `${found ? `「${found.word}」で絞り込んでいます。` : same ? "案件名が近いものを上に出しています。" : "この得意先の新しい順です。"}使うと項目と数量が入り、単価はよく使う単価で引き直します。言葉を打つと、案件名で絞り込みます。`,
        options: () => [...shown().slice(0, 6).map(pastOption), opt("参考にしない", "")],
        more: () => shown().slice(6).map(pastOption),
        apply: applyBase });
    }
    list.push({ id: "title", kind: "text", title: "案件名", q: "案件名(品名)は何ですか？", help: "打ち始めると、この得意先の過去の案件名が出ます。",
      suggest: () => uniq(past.map(x => x.title)), options: () => [], now: field("title"), apply: head("title") });
    list.push(
      { id: "copies", kind: "copies", title: "部数", q: "部数はいくつですか？", options: () => nums([100, 300, 500, 1000, 2000, 3000, 5000, 10000], "部"), now: field("copies"),
        apply: v => { model.copies = v ? String(v) : ""; applyCopies(); return ["head"]; } },
      { id: "size", kind: "size", title: "仕上がりサイズ", q: "仕上がりサイズは？", help: "カスタムは「210×297」のように入力します。",
        options: () => ["A4", "A3", "A5", "A2", "B5", "B4", "B2", "はがき(100×148)"].map(s => opt(s)), now: field("size"), apply: head("size") },
      { id: "color", kind: "color", title: "色", q: "色数は？", help: "表／裏の色数です。片面は裏が0cです。",
        options: () => COLOR_SETS.map(([label, f, b]) => opt(label, [f, b])), now: field("color"), apply: v => { model.color = v ? `${v[0]}c／${v[1]}c` : ""; return ["head"]; } },
    );
    const share = name => hints.items[name] || 0;
    const top = s => Math.max(0, ...Object.entries(hints.categories).filter(([category]) => keyForCategory(category) === secKey(s.label)).map(([, p]) => p));
    const sections = () => secKeys(model).filter(k => k !== BLANK).map(k => k.slice(PREFIX.length));
    // 過去の案件を使わないときは、半分以上の受注に入っていたものを最初から選んでおく
    list.push({ id: "cats", kind: "item", title: "区分", q: "どの区分がありますか？(いくつでも)", help: `${hints.basis}よく入る区分は選んであります。`, multi: true,
      preset: () => { const now = sections(); return now.length ? now : OD.sections.filter(s => top(s) >= 0.5).map(s => s.label); },
      now: () => keptList(sections(), sections().map(shortName)),
      options: () => [...OD.sections].sort((a, b) => top(b) - top(a)).map(s => opt(shortName(s.label), s.label, top(s) ? percent(top(s)) : "")), apply: v => applyCats(v || []) });
    const cats = OD.sections.filter(s => (value("cats") || []).includes(s.label));
    for (const s of cats) {
      const sec = secKey(s.label);
      // 出力は、上で答えた色と同じ項目を先に出す
      const color = () => sec.includes("出力") && model.color ? name => name.startsWith(model.color.replace("／", "/")) : () => false;
      const names = () => uniq((model[sec] || []).map(r => r.name));
      list.push({ id: "items:" + sec, kind: "item", title: shortName(s.label), q: `「${shortName(s.label)}」はどれがありますか？(いくつでも)`, help: `選んで「次へ」を押します。${hints.basis}`, multi: true,
        preset: () => { const now = names(); return now.length || value("base") ? now : s.items.filter(n => share(n) >= 0.5); },
        now: () => keptList(names(), names().map(shortName)),
        options: () => { const hit = color(); return s.items.filter(n => share(n) > 0 || hit(n)).sort((a, b) => hit(b) - hit(a) || share(b) - share(a)).slice(0, 8).map(n => opt(n, n, share(n) ? percent(share(n)) : "")); },
        more: () => s.items, apply: v => applyItems(sec, v || []) });
    }
    for (const s of cats) {
      const sec = secKey(s.label);
      for (const name of value("items:" + sec) || []) {
        list.push(...followSteps(sec, name));
        const now = () => rowsNamed(sec, name).map(([r]) => r.qty).filter(has);
        list.push({ id: `qty:${sec}:${name}`, kind: "qty", title: `${name}の数量`, q: `${name}の数量(台数)は？`,
          now: () => keptText(now()),
          options: () => [...(model.copies ? [opt(`部数と同じ(${Number(model.copies).toLocaleString("ja-JP")})`, "copies")] : []), ...nums([1, 2, 3, 5, 10, 50, 100])],
          apply: v => rowsNamed(sec, name).map(([r, i]) => {
            if (v === "copies") r.qty = String(model.copies || "");
            else if (v === "1式") r.qty = "1";
            else if (v) r.qty = String(v);
            return [sec, i];
          }) });
      }
    }
    return list;
  }

  // ---- 画面 ----
  const panel = el("aside", "chat screen-only");
  const log = el("div", "chatlog");
  const bar = el("div", "chatbar");
  const back = el("button", "", "← 1つ戻る"), restart = el("button", "", "最初から");
  bar.append(el("b", "", "会話で入力"), back, restart);
  const entry = el("div", "chatentry");
  const input = el("input"), send = el("button", "", "送る");
  input.placeholder = "言葉でも答えられます";
  entry.append(input, send);
  panel.append(bar, log, entry);

  const answerText = a => a.skipped ? "わからない" : a.label;
  const current = () => steps()[state.answers.length];
  const post = (url, body) => fetch(url, { method: "POST", headers: JSON_HEADERS, body: JSON.stringify(body) });

  function fit() {
    const width = state.open ? 360 : 0;
    const z = Math.max(0.8, Math.min(1.5, (window.innerWidth - width - 40) / 740));
    document.documentElement.style.setProperty("--z", z);
    document.body.classList.toggle("chatting", state.open);
    panel.hidden = !state.open;
    const top = document.querySelector(".bar").offsetHeight + "px";
    panel.style.top = top;
    document.documentElement.style.setProperty("--bar", top);
  }

  function flash(targets) {
    const rows = targets.map(t => {
      if (t === "head") return [...document.querySelectorAll(".head table tr")].slice(0, 4);
      return [cells.find(c => c.sec === t[0] && c.i === t[1])?.amount.closest("tr")];
    }).flat().filter(Boolean);
    rows.forEach(r => r.classList.add("flash"));
    rows[0]?.scrollIntoView({ block: "center", behavior: "smooth" });
    setTimeout(() => rows.forEach(r => r.classList.remove("flash")), 2500);
  }

  // how: "keep"(そのまま) / "skip"(わからない) のときは、見積書を変えない
  async function answer(step, v, label, how) {
    if (how) {
      const now = step.now?.();
      v = now ? now.v : step.multi ? [] : SKIP;
      label = now ? now.label : "";
    }
    state.snaps.push(JSON.stringify(model));
    state.answers.push({ id: step.id, v, label, skipped: how === "skip" });
    asked = null; found = null; chosen = new Set(); chosenFor = null; input.value = "";
    const targets = how ? [] : await step.apply(v);
    store(); render(); lookup();
    await suggest();
    draw();
    flash(targets);
  }

  // 指定した質問まで戻す。見積書もその時点の内容に戻る
  async function rewind(index) {
    if (index < 0 || index >= state.answers.length) return;
    const snap = JSON.parse(state.snaps[index]);
    delete snap.actual; delete snap.id;
    state.answers.length = index; state.snaps.length = index;
    asked = null; found = null; chosen = new Set(); chosenFor = null;
    for (const k of secKeys(model)) delete model[k];
    Object.assign(model, snap);
    store(); render(); lookup();
    await suggest();
    draw();
  }

  async function suggest() {
    await loadHints();
    const key = JSON.stringify([model.client || "", model.title || ""]);
    if (key === pastKey) return;
    past = model.client ? await (await fetch("api/similar?" + new URLSearchParams({ client: model.client, title: model.title || "" }))).json() : [];
    pastKey = key;
    render();
  }

  const learn = () => {};   // 言い換えの記憶は、まだ持たない


  const listFor = step => [...(step.all ? step.all() : step.more ? step.more() : step.options().map(o => o.value))].filter(v => typeof v === "string" && v);

  // 過去の案件を、打った言葉で絞り込む
  async function narrow(word) {
    const list = await (await fetch("api/similar?" + new URLSearchParams({ client: model.client, q: word }))).json();
    found = list.length ? { word, list } : null;
    asked = list.length ? null : { text: word, message: `「${word}」を含む案件は、ありませんでした。`, options: [] };
    input.value = "";
    draw();
  }

  function type() {
    const text = input.value.trim(), step = current();
    if (!text || !step) return;
    const read = t => interpret(t, { kind: step.kind, values: listFor(step), aliases });
    let res = read(text);
    if (res?.command === "back") { input.value = ""; return rewind(state.answers.length - 1); }
    if (res?.command === "skip") {
      if (!step.noSkip) return answer(step, SKIP, "", "skip");
      res = null;
    }
    if (step.now?.() && /^(そのまま|いまのまま|このまま|変えない)$/.test(text)) return answer(step, SKIP, "", "keep");
    if (step.id === "base") {
      if (/^(参考にしない|しない|使わない|いいえ|なし)$/.test(text)) return answer(step, "", "参考にしない");
      return narrow(text);
    }
    if (step.multi) return typeMany(step, text);
    if (step.kind === "confirm" && res && res.value === false) { input.value = ""; return rewind(state.answers.findIndex(a => a.id === step.redo)); }
    if (res && "value" in res) return answer(step, res.value, res.label);
    if (step.free) {
      if (!res) return answer(step, text, text);
      res.ask = [...res.ask, { value: text, label: `「${text}」のまま` }];
    }
    asked = res ? { text, message: `「${text}」は、次のどれかですか？`, options: res.ask }
      : { text, message: `「${text}」は分かりませんでした。上のボタンから選ぶか、言い方を変えてください。`, options: [] };
    if (!res) learn(step, text, "");
    input.value = "";
    draw();
  }

  // 加工は「断裁と梱包」のようにまとめて打てる
  function typeMany(step, text) {
    if (/^(なし|無し|ない|いらない|不要)$/.test(text)) return answer(step, [], "なし");
    if (/^(次|次へ|以上|ok)$/i.test(text)) return answer(step, [...chosen], chosen.size ? [...chosen].map(shortName).join("、") : "なし");
    const options = [], unknown = [];
    for (const word of text.split(/[、,，&＋+]|と(?!じ)/).map(w => w.trim()).filter(Boolean)) {
      const res = interpret(word, { kind: step.kind, values: listFor(step), aliases });
      if (res && "value" in res) chosen.add(res.value);
      else if (res?.ask) options.push(...res.ask.map(o => ({ ...o, word })));
      else { unknown.push(word); learn(step, word, ""); }
    }
    asked = { text, options, message: [options.length ? "次のどれかですか？(押すと選びます)" : "",
      unknown.length ? `「${unknown.join("」「")}」は分かりませんでした。` : "",
      !options.length && !unknown.length ? "選びました。よければ「次へ」を押してください。" : ""].join("") };
    input.value = "";
    draw();
  }

  function choices(step) {
    const box = el("div", "choices");
    const button = (o, onclick) => {
      const b = el("button", "", o.label);
      if (o.note) b.append(el("small", "", o.note));
      if (step.multi && chosen.has(o.value)) b.classList.add("on");
      b.onclick = () => onclick(b);
      return b;
    };
    const toggle = name => { chosen.has(name) ? chosen.delete(name) : chosen.add(name); draw(); };
    const options = step.options();
    const now = step.now?.();
    if (now) {
      const keep = el("button", "keep", now.label);
      keep.onclick = () => answer(step, SKIP, "", "keep");
      box.append(keep);
    }
    for (const o of options) {
      box.append(button(o, () => {
        if (o.redo) rewind(state.answers.findIndex(a => a.id === o.redo));
        else if (step.multi) toggle(o.value);
        else answer(step, o.value, o.label);
      }));
    }
    if (step.multi) {
      for (const name of chosen) if (!options.some(o => o.value === name)) box.append(button(opt(name), () => toggle(name)));
    }
    const others = (step.more?.() || []).map(x => typeof x === "string" ? opt(x) : x);
    if (others.length) {
      const s = el("select");
      s.append(el("option", "", "ほかから選ぶ…"));
      others.forEach(o => s.append(el("option", "", o.label)));
      s.onchange = () => {
        const o = others[s.selectedIndex - 1];
        if (!step.multi) return answer(step, o.value, o.label);
        chosen.add(o.value); draw();
      };
      box.append(s);
    }
    const foot = el("div", "foot");
    if (step.multi) {
      const next = el("button", "next", "次へ");
      next.onclick = () => answer(step, [...chosen], chosen.size ? [...chosen].map(shortName).join("、") : "なし");
      foot.append(next);
    }
    if (!step.noSkip) {
      const skip = el("button", "skip", "わからない(飛ばす)");
      skip.onclick = () => answer(step, SKIP, "", "skip");
      foot.append(skip);
    }
    const wrap = el("div");
    wrap.append(box, foot);
    return wrap;
  }

  function reply(step) {
    const box = el("div", "choices");
    for (const o of asked.options) {
      const b = el("button", "", `${o.label} ですか？`);
      b.onclick = () => {
        learn(step, o.word || asked.text, o.value);
        if (!step.multi) return answer(step, o.value, o.label);
        chosen.add(o.value);
        asked.options = asked.options.filter(x => x !== o);
        draw();
      };
      box.append(b);
    }
    return [el("div", "msg", asked.message), box];
  }

  function draw() {
    const all = steps();
    log.replaceChildren(el("div", "msg", "順番にお聞きします。答えた欄は見積書で光ります。会話で答えた欄は上書きされ、戻ると見積書もその時点に戻ります。"));
    state.answers.forEach((a, k) => {
      const step = all.find(s => s.id === a.id);
      if (!step) return;
      const me = el("button", "me", answerText(a));
      me.title = "ここから答え直す";
      me.onclick = () => rewind(k);
      log.append(el("div", "msg", step.title), me);
    });
    const step = all[state.answers.length];
    if (step?.multi && chosenFor !== step.id) { chosen = new Set(step.preset()); chosenFor = step.id; }
    if (step) {
      const q = el("div", "msg now", typeof step.q === "function" ? step.q() : step.q);
      if (step.help) q.append(el("small", "", step.help));
      log.append(q, choices(step));
      if (asked) log.append(...reply(step));
    } else {
      const skipped = state.answers.filter(a => a.skipped).map(a => all.find(s => s.id === a.id)?.title).filter(Boolean);
      const done = el("div", "msg now", "ひととおり入りました。見積書を確認して、よければ「保存」を押してください。");
      if (skipped.length) done.append(el("small", "", `飛ばした項目: ${skipped.join("、")}`));
      log.append(done);
    }
    entry.hidden = !step;
    back.disabled = !state.answers.length;
    log.scrollTop = log.scrollHeight;
  }

  back.onclick = () => rewind(state.answers.length - 1);
  restart.onclick = () => { if (state.answers.length && confirm("会話で入れた内容を取り消して、最初からにしますか?")) rewind(0); };
  send.onclick = type;
  input.onkeydown = e => { if (e.key === "Enter" && !e.isComposing) type(); };

  // 打っている途中の候補(得意先・案件名)
  suggestOn(input, () => current()?.suggest?.() || []);

  window.startChat = async () => {
    document.body.append(panel);
    const open = el("button", "", "会話で入力");
    open.onclick = async () => { state.open = !state.open; store(); fit(); if (state.open) { await suggest(); draw(); } };
    document.querySelector(".bar").prepend(open);
    window.addEventListener("resize", fit);
    new ResizeObserver(fit).observe(document.querySelector(".bar"));   // 上の帯が2行になっても重ならないように
    fit();
    if (state.open) { await suggest(); draw(); }
  };
  if (window.sheetReady) window.startChat();
})();
