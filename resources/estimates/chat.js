// 会話モード。指針は docs/設計.md「会話モード」。
// 答えの配列だけを保存し、次の質問は答えから組み立てる。金額はここでは作らない(単価は見積書側が実績から引く)。
// 打った言葉の解釈は interpret.js。画面側(sheet.html)の model / opts / render / lookup を使う。
(() => {
  const KEY = "chatState2:" + model.pid;   // 会話は案ごと
  const state = JSON.parse(sessionStorage.getItem(KEY) || "null") || { open: false, answers: [], snaps: [] };
  const store = () => sessionStorage.setItem(KEY, JSON.stringify(state));
  let sug = { basis: "", plate: [], print: [], ban: [], paper: [], finishing: [], destination: [] }, sugSize = null;
  let aliases = { words: {}, learned: {} };
  let asked = null;          // 打った言葉への返事 {text, message, options}
  let chosen = new Set();    // 加工(複数選択)で選んでいる項目

  const COLOR_SETS = [["4c／4c", 4, 4], ["4c／0c", 4, 0], ["4c／1c", 4, 1], ["1c／1c", 1, 1], ["1c／0c", 1, 0]];
  const SKIP = null;
  const opt = (label, value = label, note = "") => ({ label, value, note });
  const nums = (list, suffix = "") => list.map(n => opt(n.toLocaleString("ja-JP") + suffix, n));
  const share = list => list.map(([name, p]) => opt(name, name, `過去の${p < 0.01 ? "1割未満" : Math.round(p * 100) + "%"}`));
  const value = id => state.answers.find(a => a.id === id)?.v;
  const partNames = () => value("split") === 2 ? ["表紙", "本文"] : [""];

  // ---- 台数・連数 ----
  function quantity(i) {
    const copies = value("copies"), pages = value(`pages${i}`), color = value(`color${i}`), imp = value(`imp${i}`), cut = value(`cut${i}`);
    if (!copies || !pages || !color || !imp || !cut) return null;
    const per = imp * (color[1] ? 2 : 1), units = Math.max(1, Math.ceil(pages / per)), main = Math.ceil(copies * pages / per);
    const spare = (value(`spare${i}`) || 0) * units, sheets = main + spare, parent = Math.ceil(sheets / cut);
    return { units, sheets, spare, reams: parent / 1000, cut, front: color[0], back: color[1] };
  }

  // ---- 見積書への書き込み ----
  const rowAt = (sec, i) => { while (model[sec].length <= i) model[sec].push({}); return model[sec][i]; };
  const paperRows = () => opts.paper;
  const head = key => v => { model[key] = v || ""; return ["head"]; };

  function writeQuantity(i) {
    const q = quantity(i), part = partNames()[i];
    if (!q) return [];
    for (const sec of ["plate", "print"]) Object.assign(rowAt(sec, i), { colors: String(q.front), extra: q.back ? String(q.back) : "", units: String(q.units), note: part });
    Object.assign(rowAt("print", i), { cut: String(q.cut), qty: String(Math.ceil(q.sheets / q.units)) });   // t は1台あたりの通し
    Object.assign(rowAt("paper", i), { reams: String(q.reams), note: part });
    const color = value(`color${i}`);
    model.calc[i] = { pages: value(`pages${i}`), imposition: value(`imp${i}`), sides: color[1] ? "2" : "1", cut: q.cut, spare: value(`spare${i}`) || 0, percent: 0 };
    delete model.helperRows;
    model.copiesApplied = model.copies;
    return [["plate", i], ["print", i], ["paper", i]];
  }

  // 制作・製版: 上の区切りはRIP、下の区切りは本機校正と本紙校正
  function writeProofs() {
    const rounds = v => v === 2 ? ["初校", "再校"] : v === 1 ? ["初校"] : [];
    const block = names => names.flatMap(name => {
      let first = true;
      return rounds(value("proof_" + name)).flatMap(round => partNames().map((part, i) => {
        const q = quantity(i), color = value(`color${i}`), both = color && color[1] && color[0] === color[1];
        const row = { name: first ? name : "", size: round, note: part };
        if (color) row.colors = String(both ? color[0] : color[0] + color[1]);
        if (q) row.units = String(both ? q.units * 2 : q.units);
        first = false;
        return row;
      }));
    });
    const pad = rows => [...rows, ...Array.from({ length: Math.max(0, 5 - rows.length) }, () => ({}))];
    model.production = [...pad(block(["RIP"])), ...pad(block(["本機校正", "本紙校正"]))];
    return model.production.map((r, i) => ["production", i]).filter(([, i]) => model.production[i].size);
  }

  // ---- 質問の一覧(答えに応じて組み立てる) ----
  // kind は打った言葉の解釈のしかた
  function steps() {
    const list = [
      { id: "client", kind: "text", title: "得意先", q: "得意先はどちらですか？", help: "下の欄に入力してください。", options: () => [], apply: head("client") },
      { id: "title", kind: "text", title: "品名", q: "品名は何ですか？", help: "下の欄に入力してください。", options: () => [], apply: head("title") },
      { id: "copies", kind: "copies", title: "部数", q: "部数はいくつですか？", options: () => nums([100, 300, 500, 1000, 2000, 3000, 5000, 10000], "部"),
        apply: v => { model.copies = v ? String(v) : ""; applyCopies(); return ["head"]; } },
      { id: "size", kind: "size", title: "仕上がりサイズ", q: "仕上がりサイズは？", help: "カスタムは「210×297」のように入力します。", options: () => ["A4", "A3", "A5", "A2", "B5", "B4", "B2", "はがき(100×148)"].map(s => opt(s)), apply: head("size") },
      { id: "split", kind: "split", title: "表紙と本文", q: "表紙と本文を分けますか？", help: "色数や紙が違う冊子は分けます。", options: () => [opt("分けない", 1), opt("表紙と本文に分ける", 2)], noSkip: true,
        apply: () => [] },
    ];
    partNames().forEach((part, i) => {
      const tag = part ? `【${part}】` : "", title = t => tag + t;
      const ban = () => value(`ban${i}`), brand = () => value(`brand${i}`);
      const brands = () => [...new Set(paperRows().filter(p => !ban() || p[1] === ban()).map(p => p[0]))];
      const thicks = () => [...new Set(paperRows().filter(p => p[0] === brand() && (!ban() || p[1] === ban())).map(p => p[2]))];
      list.push(
        { id: `pages${i}`, kind: "pages", title: title("ページ数"), q: title("ページ数は？"), help: "両面印刷の1枚ものは2ページです。", options: () => nums(part === "表紙" ? [2, 4] : [1, 2, 4, 8, 16, 32, 48, 64], "P"), apply: () => [] },
        { id: `color${i}`, kind: "color", title: title("色"), q: title("色数は？"), help: "表／裏の色数です。片面は裏が0cです。", options: () => COLOR_SETS.map(([label, f, b]) => opt(label, [f, b])), apply: v => {
            if (!v) return [];
            const text = partNames().map((p, k) => { const c = value(`color${k}`); return c ? `${p}${c[0]}c／${c[1]}c` : ""; }).filter(Boolean).join(" ");
            model.color = text; return ["head"];
          } },
        { id: `imp${i}`, kind: "imp", title: title("面付"), q: title("面付は？"), help: "印刷する紙の片面に並ぶページ数です。", options: () => nums([1, 2, 4, 8, 16], "面"), apply: () => [] },
        { id: `cut${i}`, kind: "cut", title: title("取り数"), q: title("原紙からの取り数は？"), help: "原紙1枚から、印刷する紙が何枚取れるかです。", options: () => nums([1, 2, 4, 8], "取"), apply: () => [] },
        { id: `spare${i}`, kind: "spare", title: title("予備紙"), q: title("予備紙は1台につき何枚ですか？"), help: "決め方は現場に確認中です。分からなければ0枚で計算します。", options: () => [opt("分からない(予備紙なし)", 0), ...nums([50, 100, 200, 300], "枚")], noSkip: true, apply: () => [] },
        { id: `calc${i}`, kind: "confirm", title: title("台数・連数"), noSkip: true, redo: `imp${i}`,
          q: () => { const q = quantity(i); return q ? title(`台数${q.units}台、通し${q.sheets.toLocaleString("ja-JP")}枚${q.spare ? "" : "(予備紙なし)"}、${q.reams}連になります。よいですか？`) : title("分からない項目があるので、台数と連数は計算できません。見積書で直接入れてください。"); },
          options: () => quantity(i) ? [opt("はい", true), { label: "面付から直す", value: false, redo: `imp${i}` }] : [opt("次へ", false)],
          apply: v => v ? writeQuantity(i) : [] },
        { id: `ban${i}`, kind: "ban", title: title("用紙の判"), q: title("用紙の判は？"), help: sug.basis, options: () => share(sug.ban), more: () => BANS,
          apply: v => { rowAt("paper", i).ban = v || ""; return [["paper", i]]; } },
        { id: `brand${i}`, kind: "brand", title: title("用紙の銘柄"), q: title("用紙の銘柄は？"), help: sug.basis,
          options: () => share(sug.paper.filter(([n]) => brands().includes(n))).slice(0, 6), more: brands,
          apply: v => { rowAt("paper", i).name = v || ""; return [["paper", i]]; } },
        { id: `thick${i}`, kind: "thick", title: title("用紙の厚み"), q: title("厚み(連量)は？"),
          options: () => thicks().slice(0, 8).map(t => opt(t)), all: thicks,
          apply: v => {
            if (!v) return [];
            const t = String(v), r = rowAt("paper", i);
            r.kg = String(parseFloat(t)); r.tunit = /μ|µ/.test(t) ? "μ" : "kg";
            return [["paper", i]];
          } },
        ...[["plate", "刷版"], ["print", "印刷(機械の大きさ)"]].map(([sec, label]) => (
          { id: `${sec}${i}`, kind: sec, title: title(label), q: title(`${label}はどれですか？`), help: sug.basis,
            options: () => {
              const list = share(sug[sec]).slice(0, 5), same = sec === "print" ? value(`plate${i}`) : null;
              return same ? [...list.filter(o => o.value === same), ...list.filter(o => o.value !== same)] : list;
            },
            more: () => opts[sec], apply: v => { rowAt(sec, i).name = v || ""; return [[sec, i]]; } })),
      );
    });
    for (const name of ["RIP", "本機校正", "本紙校正"]) {
      list.push({ id: "proof_" + name, kind: "proof", title: name, q: `${name}はありますか？`, options: () => [opt("初校と再校", 2), opt("初校だけ", 1), opt("なし", 0)], apply: () => writeProofs() });
    }
    list.push({ id: "finishing", kind: "finishing", title: "加工", q: "加工はありますか？(いくつでも)", help: "選んで「次へ」を押します。数量はこのあと聞きます。", multi: true,
      options: () => share(sug.finishing).slice(0, 8), more: () => opts.finishing,
      apply: v => {
        for (let k = 0; k < model.finishing.length; k++) if (model.finishing[k].fromChat) model.finishing[k] = {};
        return (v || []).map((name, k) => { Object.assign(rowAt("finishing", k), { name, fromChat: true }); return ["finishing", k]; });
      } });
    (value("finishing") || []).forEach((name, k) => {
      list.push({ id: `qty${k}`, kind: "qty", title: `${name}の数量`, q: `${name}の数量は？`,
        options: () => [...(value("copies") ? [opt(`部数と同じ(${value("copies").toLocaleString("ja-JP")}部)`, "copies")] : []), opt("一式", "1式"), ...nums([1, 2, 5, 10, 50, 100])],
        apply: v => {
          const r = rowAt("finishing", k);
          if (v === "copies") Object.assign(r, { qty: String(model.copies || ""), unit: "部" });
          else if (v === "1式") Object.assign(r, { qty: "1", unit: "式" });
          else if (v) Object.assign(r, { qty: String(v), unit: "" });
          return [["finishing", k]];
        } });
    });
    list.push({ id: "dest", kind: "dest", title: "納品先", q: "納品先はどこですか？", help: "実績の運賃を入れます。", options: () => [...share(sug.destination).slice(0, 6), opt("運賃なし", "")], more: () => opts.destination,
      apply: v => { model.freight = v ? { dest: v } : {}; return ["freight"]; } });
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
      if (t === "freight") return [freightInput.closest("tr")];
      return [cells.find(c => c.sec === t[0] && c.i === t[1])?.amount.closest("tr")];
    }).flat().filter(Boolean);
    rows.forEach(r => r.classList.add("flash"));
    rows[0]?.scrollIntoView({ block: "center", behavior: "smooth" });
    setTimeout(() => rows.forEach(r => r.classList.remove("flash")), 2500);
  }

  async function answer(step, v, label) {
    state.snaps.push(JSON.stringify(model));
    state.answers.push({ id: step.id, v, label });
    asked = null; chosen = new Set(); input.value = "";
    const targets = step.apply(v);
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
    asked = null; chosen = new Set();
    Object.assign(model, snap);
    store(); render(); lookup();
    await suggest();
    draw();
  }

  async function suggest() {
    const size = value("size") || "";
    if (size === sugSize) return;
    sug = await (await fetch("api/suggest?size=" + encodeURIComponent(size))).json();
    sugSize = size;
  }

  // 「〜ですか？」で選ばれた言葉は覚えて、次からそのまま通す
  const LEARN = ["plate", "print", "ban", "brand", "finishing", "dest"];
  function learn(step, text, chosenValue) {
    if (!LEARN.includes(step.kind)) return;
    if (chosenValue) aliases.learned[text.normalize("NFKC").toLowerCase().replace(/\s+/g, "")] = chosenValue;
    post("api/learn", { kind: step.kind, text, chosen: chosenValue || "" });
  }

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
    asked = res ? { text, message: `「${text}」は、次のどれかですか？`, options: res.ask }
      : { text, message: `「${text}」は分かりませんでした。上のボタンから選ぶか、言い方を変えてください。`, options: [] };
    if (!res) learn(step, text, "");
    input.value = "";
    draw();
  }

  // 加工は「断裁と梱包」のようにまとめて打てる
  function typeMany(step, text) {
    if (/^(なし|無し|ない|いらない|不要)$/.test(text)) return answer(step, [], "なし");
    if (/^(次|次へ|以上|ok)$/i.test(text)) return answer(step, [...chosen], chosen.size ? [...chosen].join("、") : "なし");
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
      next.onclick = () => answer(step, [...chosen], chosen.size ? [...chosen].join("、") : "なし");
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
    aliases = await (await fetch("api/aliases")).json();
    fit();
    if (state.open) { await suggest(); draw(); }
  };
  if (window.sheetReady) window.startChat();
})();
