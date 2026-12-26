import app from "flarum/admin/app";
import Extend from "flarum/common/extenders";
import LinkButton from "flarum/common/components/LinkButton";

import DefaultImages from "./components/DefaultImages";
import GalleryImages from "./components/GalleryImages";
import StorageReport from "./components/StorageReport";
import { formatBytes } from "../common/util";

const README =
  "https://github.com/TryHackX/flarum-cover-studio#support-the-project";

const t = (key: string, params: Record<string, unknown> = {}) =>
  app.translator.trans(`tryhackx-cover-studio.admin.${key}`, params);

const tab = (id: string, icon: string) => () => ({
  id,
  icon,
  label: t(`tabs.${id}`),
});
const section = (id: string, parent: string) => () => ({
  id,
  tab: parent,
  label: t(`sections.${id}`),
});

const setting =
  (name: string, section: string, options: () => { type: string }) => () => ({
    setting: `tryhackx-cover-studio.${name}`,
    section,
    label: t(`${name}_label`),
    help: t(`${name}_help`),
    ...options(),
  });

const BOOLEAN = () => ({ type: "boolean" });
const PIXELS = () => ({ type: "number", min: 96, max: 600 });

const limitInForce = () => {
  const stored =
    Number(app.data.settings["tryhackx-cover-studio.max_size"]) || 2048;
  const real = Number(app.forum.attribute("tryhackx-cover-studio.max_size"));

  return real && real < stored
    ? [
        " ",
        <strong>
          {t("max_size_in_force", { max: formatBytes(real * 1024) })}
        </strong>,
      ]
    : null;
};

export default [
  new Extend.Admin()
    .tab(tab("look", "fas fa-panorama"), 40)
    .tab(tab("images", "fas fa-images"), 30)
    .tab(tab("storage", "fas fa-hdd"), 20)

    .section(section("profile", "look"), 40)
    .section(section("places", "look"), 30)
    .section(section("editor", "look"), 20)
    .section(section("images", "images"), 40)
    .section(section("limits", "storage"), 40)
    .section(section("files", "storage"), 30)

    .setting(setting("cover_height", "profile", PIXELS))
    .setting(setting("cover_height_mobile", "profile", PIXELS))
    .setting(
      setting("overlay", "profile", () => ({
        type: "select",
        options: {
          gradient: t("overlay_gradient"),
          darken: t("overlay_darken"),
          none: t("overlay_none"),
        },
        default: "gradient",
      }))
    )
    .setting(setting("show_on_popover", "places", BOOLEAN))
    .setting(setting("show_on_directory", "places", BOOLEAN))
    .setting(setting("profile_button", "places", BOOLEAN))
    .setting(setting("media_picker", "editor", BOOLEAN))
    .setting(setting("shrink_photos", "editor", BOOLEAN))
    .setting(setting("phone_position", "editor", BOOLEAN))
    .setting(setting("avatar_focus", "editor", BOOLEAN))

    .customSetting(() => <DefaultImages kind="cover" />, 30, "images")
    .customSetting(() => <DefaultImages kind="avatar" />, 20, "images")
    .customSetting(() => <GalleryImages />, 10, "images")

    .setting(
      setting("max_size", "limits", () => ({
        type: "number",
        min: 64,
        max: 20480,
        help: [t("max_size_help"), limitInForce()],
      }))
    )
    .setting(
      setting("uploads_per_day", "limits", () => ({
        type: "number",
        min: 0,
        max: 1000,
      }))
    )
    .customSetting(() => <StorageReport />, 0, "files")
    .customSetting(
      () => (
        <LinkButton
          className="Button CoverStudio-support"
          icon="fas fa-heart"
          href={README}
          external={true}
          target="_blank"
        >
          {t("support")}
        </LinkButton>
      ),
      -10,
      "files"
    )

    .permission(
      () => ({
        icon: "fas fa-panorama",
        label: t("permission.set_cover"),
        permission: "tryhackx-cover-studio.setCover",
      }),
      "start"
    ),
];
