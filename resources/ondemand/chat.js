// 会話モード。サンエー版の会話(chat.js)を、オンデマンドの質問に置き換えたもの。
// 答えの配列だけを保存し、次の質問は答えから組み立てる。金額はここでは作らない(単価は見積書側が実績から引く)。
// 打った言葉の解釈は interpret.js。画面側(sheet.html)の model / OD / render / lookup を使う。
(() => {
  const KEY = "odChat:" + model.pid;   // 会話は案ごと
  const state = JSON.parse(sessionStorage.getItem(KEY) || "null") || { open: false, answers: [], snaps: [] };
  const store = () => sessionStorage.setItem(KEY, JSON.stringify(state));
  let sug = { basis: "", items: {}, past: [] }, sugClient = null;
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

  // 項目の続きの欄(判型・色数・部品名・宛先)。選べるものがある欄だけ聞く
  function followSteps(sec, name) {
    const works = OD.works.filter(w => w[0] === name);
    const uniq = list => [...new Set(list.filter(Boolean))];
    const rows = () => rowsNamed(sec, name);
    const size = () => rows()[0]?.[0].size || "";
    const fields = isShipping(sec)
      ? [["dest", "宛先", () => OD.destinations[name] || [], 1]]
      : [["size", "判型", () => uniq(works.map(w => w[1])), 2],
        ["colors", "色数", () => uniq(works.filter(w => !size() || w[1] === size()).map(w => w[2]).filter(x => x !== "0")), 2]];
    fields.push(["part", "部品名", () => OD.parts[name] || [], 1]);
    const enough = { size: uniq(works.map(w => w[1])).length, colors: uniq(works.map(w => w[2]).filter(x => x !== "0")).length,
      part: (OD.parts[name] || []).length, dest: (OD.destinations[name] || []).length };
    return fields.filter(([key, , , min]) => enough[key] >= min).map(([key, label, choices]) => {
      const now = () => uniq(rows().map(([r]) => r[key]));
      return { id: `${key}:${sec}:${name}`, kind: "item", free: key === "dest" || key === "part", title: `${name}の${label}`, q: `${name}の${label}は？`,
        options: () => [...(now().length ? [opt(`いまのまま(${now().join("・")})`, "keep")] : []), ...choices().slice(0, 8).map(x => opt(x))],
        more: choices,
        apply: v => rows().map(([r, i]) => {
          if (v && v !== "keep") {
            r[key] = String(v);
            if (key === "size") r.colors = works.find(w => w[1] === v)?.[2] || "";
          }
          return [sec, i];
        }) };
    });
  }

  // ---- 質問の一覧(答えに応じて組み立てる) ----
  // kind は打った言葉の解釈のしかた
  function steps() {
    const list = [
      { id: "client", kind: "client", free: true, title: "得意先", q: "得意先はどちらですか？", help: "下の欄に打つか、選んでください。",
        options: () => OD.clients.slice(0, 6).map(c => opt(c)), more: () => OD.clients, apply: head("client") },
      { id: "title", kind: "text", title: "品名", q: "品名は何ですか？", help: "下の欄に入力してください。", options: () => [], apply: head("title") },
    ];
    if (value("client") && (sug.past.length || state.answers.some(a => a.id === "base"))) {
      list.push({ id: "base", kind: "base", title: "元にする仕事", q: "過去の仕事を元にしますか？", help: "項目と台数が入ります。単価は直近の実績で引き直します。",
        options: () => [...sug.past.slice(0, 6).map(x => opt(pastLabel(x), x.id, `当時の合計 ${comma(x.total)}円 / ${x.rows}行`)), opt("元にしない", "")],
        apply: applyBase });
    }
    list.push(
      { id: "copies", kind: "copies", title: "部数", q: "部数はいくつですか？", options: () => nums([100, 300, 500, 1000, 2000, 3000, 5000, 10000], "部"),
        apply: v => { model.copies = v ? String(v) : ""; applyCopies(); return ["head"]; } },
      { id: "size", kind: "size", title: "仕上がりサイズ", q: "仕上がりサイズは？", help: "カスタムは「210×297」のように入力します。",
        options: () => ["A4", "A3", "A5", "A2", "B5", "B4", "B2", "はがき(100×148)"].map(s => opt(s)), apply: head("size") },
      { id: "color", kind: "color", title: "色", q: "色数は？", help: "表／裏の色数です。片面は裏が0cです。",
        options: () => COLOR_SETS.map(([label, f, b]) => opt(label, [f, b])), apply: v => { model.color = v ? `${v[0]}c／${v[1]}c` : ""; return ["head"]; } },
    );
    const share = name => sug.items[name] || 0;
    const top = s => Math.max(0, ...s.items.map(share));
    list.push({ id: "cats", kind: "item", title: "区分", q: "どの区分がありますか？(いくつでも)", help: "選んで「次へ」を押します。", multi: true,
      preset: () => secKeys(model).filter(k => k !== BLANK).map(k => k.slice(PREFIX.length)),
      options: () => OD.sections.map(s => opt(shortName(s.label), s.label, top(s) ? percent(top(s)) : "")), apply: v => applyCats(v || []) });
    const cats = OD.sections.filter(s => (value("cats") || []).includes(s.label));
    for (const s of cats) {
      const sec = secKey(s.label);
      list.push({ id: "items:" + sec, kind: "item", title: shortName(s.label), q: `「${shortName(s.label)}」はどれがありますか？(いくつでも)`, help: `選んで「次へ」を押します。${sug.basis}`, multi: true,
        preset: () => [...new Set((model[sec] || []).map(r => r.name).filter(Boolean))],
        options: () => s.items.filter(n => share(n) > 0).sort((a, b) => share(b) - share(a)).slice(0, 8).map(n => opt(n, n, percent(share(n)))),
        more: () => s.items, apply: v => applyItems(sec, v || []) });
    }
    for (const s of cats) {
      const sec = secKey(s.label);
      for (const name of value("items:" + sec) || []) {
        list.push(...followSteps(sec, name));
        const now = () => rowsNamed(sec, name).map(([r]) => r.qty).filter(has);
        list.push({ id: `qty:${sec}:${name}`, kind: "qty", title: `${name}の数量`, q: `${name}の数量(台数)は？`,
          options: () => [...(now().length ? [opt(`いまのまま(${now().join("・")})`, "keep")] : []),
            ...(value("copies") ? [opt(`部数と同じ(${value("copies").toLocaleString("ja-JP")})`, "copies")] : []), ...nums([1, 2, 3, 5, 10, 50, 100])],
          apply: v => rowsNamed(sec, name).map(([r, i]) => {
            if (v === "copies") r.qty = String(model.copies || "");
            else if (v === "1式") r.qty = "1";
            else if (v && v !== "keep") r.qty = String(v);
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

  const answerText = (step, a) => a.v === SKIP ? "わからない" : a.label;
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

  async function answer(step, v, label) {
    state.snaps.push(JSON.stringify(model));
    state.answers.push({ id: step.id, v, label });
    asked = null; chosen = new Set(); chosenFor = null; input.value = "";
    const targets = await step.apply(v);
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
    asked = null; chosen = new Set(); chosenFor = null;
    for (const k of secKeys(model)) delete model[k];
    Object.assign(model, snap);
    store(); render(); lookup();
    await suggest();
    draw();
  }

  async function suggest() {
    const client = model.client || "";
    if (client === sugClient) return;
    const query = "?client=" + encodeURIComponent(client);
    const [items, past] = await Promise.all([
      (await fetch("api/suggest" + query)).json(),
      client ? (await fetch("api/similar" + query)).json() : [],
    ]);
    sug = { ...items, past };
    sugClient = client;
  }

  const learn = () => {};   // 言い換えの記憶は、まだ持たない


  const listFor = step => [...(step.all ? step.all() : step.more ? step.more() : step.options().map(o => o.value))].filter(v => typeof v === "string" && v);

  function type() {
    const text = input.value.trim(), step = current();
    if (!text || !step) return;
    const read = t => interpret(t, { kind: step.kind, values: listFor(step), aliases });
    let res = read(text);
    if (res?.command === "back") { input.value = ""; return rewind(state.answers.length - 1); }
    if (res?.command === "skip") {
      if (!step.noSkip) return answer(step, SKIP, "");
      res = null;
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
    if (step.more) {
      const s = el("select");
      s.append(el("option", "", "ほかから選ぶ…"));
      step.more().forEach(x => s.append(el("option", "", x)));
      s.onchange = () => {
        if (!step.multi) return answer(step, s.value, s.value);
        chosen.add(s.value); draw();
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
      skip.onclick = () => answer(step, SKIP, "");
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
      const me = el("button", "me", answerText(step, a));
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
      const skipped = state.answers.filter(a => a.v === SKIP).map(a => all.find(s => s.id === a.id)?.title).filter(Boolean);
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
