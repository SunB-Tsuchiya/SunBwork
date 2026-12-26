// 会話で打った言葉を答えに直す部分(第2段階)。ローカルAIを載せるときはここを差し替える。
// interpret(text, {kind, values, aliases}) は次のどれかを返す。
//   {value, label}            そのまま答えにできる
//   {ask: [{value, label}]}   「〜ですか？」と確認する
//   {command: "skip"|"back"}  / null(分からない)
(() => {
  const plain = t => String(t).normalize("NFKC").toLowerCase().replace(/\s+/g, "").replace(/(でお願いします|お願いします|でおねがいします|です|でいい)[。.!！]*$/, "").replace(/[。!！?？]+$/, "");
  // ひらがなはカタカナにそろえて比べる
  const key = t => plain(t).replace(/[ぁ-ゖ]/g, c => String.fromCharCode(c.charCodeAt(0) + 0x60));

  // ---- 数(1,000 / 千 / 1万5千 / 三百) ----
  const DIGIT = { 〇: 0, 零: 0, 一: 1, 二: 2, 三: 3, 四: 4, 五: 5, 六: 6, 七: 7, 八: 8, 九: 9 };
  const UNIT = { 十: 10, 百: 100, 千: 1000 };
  function toNumber(s) {
    let total = 0, part = 0, cur = "";
    const take = () => { const n = cur === "" ? null : Number(cur); cur = ""; return n; };
    for (const c of s.replace(/,/g, "")) {
      if (/[0-9.]/.test(c)) cur += c;
      else if (c in DIGIT) cur += DIGIT[c];
      else if (c in UNIT) part += (take() ?? 1) * UNIT[c];
      else if (c === "万") { total += (part + (take() ?? 0) || 1) * 10000; part = 0; }
      else return NaN;
    }
    return total + part + (take() ?? 0);
  }
  const NUMBER = /[0-9〇零一二三四五六七八九十百千万][0-9,.〇零一二三四五六七八九十百千万]*/;

  function number(t, suffix) {
    const m = t.match(NUMBER);
    if (!m) return null;
    const v = toNumber(m[0]);
    if (!(v >= 0)) return null;
    const answer = { value: v, label: v.toLocaleString("ja-JP") + suffix };
    const rest = (t.slice(0, m.index) + t.slice(m.index + m[0].length)).replace(/部|ページ|頁|p|面付|面|取り|取|枚|台|冊|kg|キロ/g, "");
    return rest === "" ? answer : { ask: [answer] };   // 「1000部くらい」などは確認する
  }

  const COLORS = (f, b) => ({ value: [f, b], label: `${f}c／${b}c` });
  function color(t) {
    const m = t.match(/([0-9])c?[\/／\-]([0-9])c?/);
    if (m) return COLORS(+m[1], +m[2]);
    const one = /モノクロ|白黒|1色|一色|墨|スミ|1c/.test(t), four = /カラー|4色|四色|4c/.test(t);
    const both = /両面/.test(t), single = /片面/.test(t);
    if (one && four) return { ask: [COLORS(4, 1)] };
    const n = four ? 4 : one ? 1 : 0;
    if (!n) return null;
    if (both) return COLORS(n, n);
    if (single) return COLORS(n, 0);
    return { ask: [COLORS(n, n), COLORS(n, 0)] };
  }

  function size(t) {
    const s = t.replace(/エー/g, "a").replace(/ビー/g, "b").replace(/版|判|サイズ/g, "");
    const custom = s.match(/(\d{2,4})(?:mm)?[x×*](\d{2,4})/);
    if (custom) { const v = `${custom[1]}×${custom[2]}mm`; return { value: v, label: v }; }
    const std = s.match(/([ab])([1-6一二三四五六])/);
    if (std) { const v = std[1].toUpperCase() + toNumber(std[2]); return { value: v, label: v }; }
    const named = [["はがき", "はがき(100×148)"], ["葉書", "はがき(100×148)"], ["名刺", "名刺(55×91)"], ["長3", "長3封筒(120×235)"], ["角2", "角2封筒(240×332)"]].find(([w]) => s.includes(w));
    return named ? { value: named[1], label: named[1] } : null;
  }

  const fixed = (t, table) => {
    for (const [pattern, value, label] of table) if (pattern.test(t)) return { value, label };
    return null;
  };

  // ---- 一覧の項目: そのまま一致 → 言い換え → 近いもの ----
  const grams = s => new Set(s.length < 2 ? [s] : Array.from({ length: s.length - 1 }, (_, i) => s.slice(i, i + 2)));
  function near(a, b) {
    if (a.includes(b) || b.includes(a)) return 0.6 + 0.4 * Math.min(a.length, b.length) / Math.max(a.length, b.length);
    const x = grams(a), y = grams(b);
    const bigram = 2 * [...x].filter(g => y.has(g)).length / (x.size + y.size);
    const chars = new Set(a), other = new Set(b);
    const single = 2 * [...chars].filter(c => other.has(c)).length / (chars.size + other.size);
    return Math.max(bigram, single * 0.7);
  }
  function item(text, values, aliases) {
    const t = key(text);
    if (!t) return null;
    const list = [...new Set(values)];
    const exact = list.find(v => key(v) === t);
    if (exact) return { value: exact, label: exact };
    const learned = aliases.learned?.[t];
    if (learned && list.includes(learned)) {
      const others = list.filter(v => v !== learned && key(v).includes(t));   // ほかの項目にも当てはまる言葉は、覚えていても確認する
      return others.length ? { ask: [learned, ...others].slice(0, 4).map(v => ({ value: v, label: v })) } : { value: learned, label: learned };
    }
    let word = t;
    for (const [from, to] of Object.entries(aliases.words || {})) word = word.split(key(from)).join(key(to));
    const found = list.map(v => [v, near(word, key(v))]).filter(([, s]) => s >= 0.4).sort((a, b) => b[1] - a[1]).slice(0, 4);
    return found.length ? { ask: found.map(([v]) => ({ value: v, label: v })) } : null;
  }

  window.interpret = (text, { kind, values = [], aliases = {} }) => {
    const t = plain(text);
    if (!t) return null;
    if (/^(戻る|もどる|戻して|一つ戻る|1つ戻る)$/.test(t)) return { command: "back" };
    if (/^(分から(ない|ん)|わから(ない|ん)|不明|飛ばす|とばす|スキップ|未定)$/.test(t)) return { command: "skip" };
    switch (kind) {
      case "text": return { value: String(text).trim(), label: String(text).trim() };
      case "copies": return number(t, "部");
      case "pages": return number(t, "P");
      case "imp": return number(t, "面");
      case "cut": return number(t, "取");
      case "spare": return /^(なし|無し|いらない)/.test(t) ? { value: 0, label: "予備紙なし" } : number(t, "枚");
      case "color": return color(t);
      case "size": return size(t);
      case "split": return fixed(t, [[/分けない|わけない|いいえ|なし|ペラ|1枚/, 1, "分けない"], [/分け|わけ|表紙|はい|冊子/, 2, "表紙と本文に分ける"]]);
      case "proof": return fixed(t, [[/なし|無し|いらない|不要|いいえ|^0/, 0, "なし"], [/再校|2回|両方/, 2, "初校と再校"], [/初校|1回/, 1, "初校だけ"]])
        || (/^(はい|あり|いる|ある)/.test(t) ? { ask: [{ value: 2, label: "初校と再校" }, { value: 1, label: "初校だけ" }] } : null);
      case "confirm": return fixed(t, [[/^(はい|ok|よい|いい|大丈夫|それで)/, true, "はい"], [/直|違|いいえ|だめ/, false, "直す"]]);
      case "thick": { const m = t.match(/[0-9.]+/); if (!m) return null; const hit = values.find(v => parseFloat(v) === +m[0]); const v = hit || m[0] + (/μ|µ|ミクロン/.test(t) ? "μ" : "kg"); return { value: v, label: v }; }
      case "qty": { if (/一式|1式/.test(t)) return { value: "1式", label: "一式" }; if (/部数/.test(t)) return { value: "copies", label: "部数と同じ" }; return number(t, ""); }
      case "dest": return /^(なし|無し|いらない|不要)|引き?取り/.test(t) ? { value: "", label: "運賃なし" } : item(t.replace(/(都|府|県)$/, ""), values, aliases);
      default: return item(t, values, aliases);
    }
  };
})();
