import { describe, expect, it } from "vitest";
import {
  isUsableHardwareBarcode,
  normalizeHardwareBarcode,
} from "../src/scanner/hardwareScanner";

describe("hardware barcode scanner input", () => {
  it("removes common Enter and Tab suffixes", () => {
    expect(normalizeHardwareBarcode(" 8904213901838\r\n")).toBe("8904213901838");
    expect(normalizeHardwareBarcode("ABC-123\t")).toBe("ABC-123");
  });

  it("rejects accidental short input", () => {
    expect(isUsableHardwareBarcode("12\r")).toBe(false);
    expect(isUsableHardwareBarcode("526\r")).toBe(true);
  });

  it("limits values to the server barcode column", () => {
    expect(normalizeHardwareBarcode("X".repeat(250))).toHaveLength(190);
  });
});
