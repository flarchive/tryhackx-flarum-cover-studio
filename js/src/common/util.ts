export const IMAGE_TYPES = [
  "image/jpeg",
  "image/png",
  "image/webp",
  "image/gif",
];

export const ZOOM_MIN = 0.5;
export const ZOOM_MAX = 4;

export function formatBytes(bytes: number, decimals = 1): string {
  if (!Number.isFinite(bytes) || bytes <= 0) return "0 B";

  const units = ["B", "KB", "MB", "GB"];
  const i = Math.min(
    Math.floor(Math.log(bytes) / Math.log(1024)),
    units.length - 1
  );

  return `${(bytes / Math.pow(1024, i)).toLocaleString(
    document.documentElement.lang || undefined,
    { maximumFractionDigits: i === 0 ? 0 : decimals }
  )} ${units[i]}`;
}

export function clampFocus(value: number): number {
  return Number.isFinite(value) ? Math.max(0, Math.min(100, value)) : 50;
}

export function clampZoom(value: number): number {
  return Number.isFinite(value)
    ? Math.round(Math.max(ZOOM_MIN, Math.min(ZOOM_MAX, value)) * 100) / 100
    : 1;
}
