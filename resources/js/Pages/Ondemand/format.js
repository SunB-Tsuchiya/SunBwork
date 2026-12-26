export const yen = (value) => `${Math.round(value ?? 0).toLocaleString('ja-JP')}円`;
export const num = (value) => (value ?? 0).toLocaleString('ja-JP', { maximumFractionDigits: 2 });
