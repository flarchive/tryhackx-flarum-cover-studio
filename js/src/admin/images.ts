import app from "flarum/admin/app";

export interface StoredImage {
  id: number | null;
  url: string;
  thumb: string | null;
  x: number;
  y: number;
  zoom: number;
}

export type ImageSetting = "default_covers" | "default_avatars" | "gallery";

const key = (name: ImageSetting) => `tryhackx-cover-studio.${name}`;

export function storedImages(name: ImageSetting): StoredImage[] {
  try {
    return JSON.parse(app.data.settings[key(name)] || "[]");
  } catch {
    return [];
  }
}

export function keepImages(name: ImageSetting, items: StoredImage[]) {
  app.data.settings[key(name)] = JSON.stringify(items);
}
