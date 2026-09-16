export const normalizeHardwareBarcode = (value: string): string =>
  value.replace(/[\r\n\t]/g, "").trim().slice(0, 190);

export const isUsableHardwareBarcode = (value: string): boolean =>
  normalizeHardwareBarcode(value).length >= 3;
