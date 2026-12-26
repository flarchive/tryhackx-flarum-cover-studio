import app from "flarum/forum/app";
import { extend } from "flarum/common/extend";

import applyCoverToUserCards from "./applyCoverToUserCards";
import applyDefaultAvatar from "./applyDefaultAvatar";
import addCoverControls from "./addCoverControls";
import extendAvatarEditor from "./extendAvatarEditor";

export { default as extend } from "./extend";

const setting = (name: string) =>
  app.forum.attribute<string>(`tryhackx-cover-studio.${name}`);
const pixels = (name: string, fallback: number) =>
  `${Math.max(96, Math.min(Number(setting(name)) || fallback, 600))}px`;

app.initializers.add("tryhackx/flarum-cover-studio", () => {
  applyCoverToUserCards();
  applyDefaultAvatar();
  addCoverControls();
  extendAvatarEditor();

  extend(app, "mount", () => {
    document.documentElement.style.setProperty(
      "--CoverStudio-height",
      pixels("cover_height", 220)
    );
    document.documentElement.style.setProperty(
      "--CoverStudio-height-mobile",
      pixels("cover_height_mobile", 160)
    );
    document.body.classList.add(`CoverStudio-overlay-${setting("overlay")}`);
  });
});
