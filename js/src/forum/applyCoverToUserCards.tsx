import app from "flarum/forum/app";
import { extend } from "flarum/common/extend";
import UserCard from "flarum/forum/components/UserCard";
import Button from "flarum/common/components/Button";
import extractText from "flarum/common/utils/extractText";
import type User from "flarum/common/models/User";
import type Mithril from "mithril";

import CoverEditorModal from "./components/CoverEditorModal";
import FramedImage, { FramePosition } from "../common/components/FramedImage";

interface Cover extends FramePosition {
  url: string;
  thumb: string | null;
  phone?: FramePosition | null;
}

const PHONE_THUMB_ZOOM = 1.5;
const GIF = /\.gif(\?|$)/i;

const setting = <T,>(name: string) =>
  app.forum.attribute<T>(`tryhackx-cover-studio.${name}`);

function coverOf(user: User): Cover | null {
  const url = user.coverUrl?.();

  if (url) {
    const phoneX = user.coverPhoneX?.();

    return {
      url,
      thumb: user.coverThumbUrl() || null,
      x: Number(user.coverFocusX() ?? 50),
      y: Number(user.coverFocusY() ?? 50),
      zoom: Number(user.coverZoom() ?? 1),
      phone:
        typeof phoneX === "number"
          ? {
              x: phoneX,
              y: Number(user.coverPhoneY()),
              zoom: Number(user.coverPhoneZoom() ?? 1),
            }
          : null,
    };
  }

  const defaults = setting<Cover[]>("default_covers") || [];

  return defaults[Number(user.id()) % defaults.length] || null;
}

function addressFor(cover: Cover, card: boolean): string {
  if (!cover.thumb) return cover.url;
  if (card) return cover.thumb;
  if (GIF.test(cover.url))
    return !GIF.test(cover.thumb) &&
      matchMedia("(prefers-reduced-motion: reduce)").matches
      ? cover.thumb
      : cover.url;

  return app.screen() === "phone" &&
    (cover.phone || cover).zoom <= PHONE_THUMB_ZOOM
    ? cover.thumb
    : cover.url;
}

function changeButton(user: User): Mithril.Children {
  if (
    user !== app.session.user ||
    !user.canSetCover() ||
    !setting("profile_button")
  )
    return null;

  const label = app.translator.trans(
    `tryhackx-cover-studio.forum.controls.${
      user.coverUrl() ? "change_cover" : "add_cover"
    }`
  );

  return (
    <Button
      className="Button CoverStudio-changeCover"
      icon="fas fa-camera"
      aria-label={extractText(label)}
      onclick={() => app.modal.show(CoverEditorModal, { user })}
    >
      {label}
    </Button>
  );
}

export default function applyCoverToUserCards() {
  extend(
    UserCard.prototype,
    "view",
    function (this: UserCard, vnode: Mithril.Vnode<{ className?: string }>) {
      const { user, className = "" } = this.attrs;

      if (!user || !vnode?.attrs || !Array.isArray(vnode.children)) return;

      const popover = className.includes("UserCard--popover");
      const directory = className.includes("UserCard--directory");

      if (className.includes("Hero")) vnode.children.push(changeButton(user));

      if (popover && !setting("show_on_popover")) return;
      if (directory && !setting("show_on_directory")) return;

      const cover = coverOf(user);

      if (!cover) return;

      const card = popover || directory;

      vnode.attrs.className = `${
        vnode.attrs.className || ""
      } CoverStudio-hasCover`;
      vnode.children.unshift(
        <div className="CoverStudio-cover CoverStudio-frame" aria-hidden="true">
          <FramedImage
            {...((card && cover.phone) || cover)}
            url={addressFor(cover, card)}
            phone={card ? null : cover.phone}
            lazy={directory}
          />
          <div className="CoverStudio-cover-overlay" />
        </div>
      );
    }
  );
}
