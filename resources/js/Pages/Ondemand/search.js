// 検索用に表記をそろえる。全角・半角、大文字・小文字、ひらがな・カタカナ、空白や中黒の違いを区別しない
export const searchKey = (text) =>
    String(text ?? '')
        .normalize('NFKC')
        .toLowerCase()
        .replace(/[ぁ-ゖ]/g, (c) => String.fromCharCode(c.charCodeAt(0) + 0x60))
        .replace(/[\s・･.,、。()（）\-‐ー－―_]/g, '');
