import app from "flarum/forum/app";
import { extend } from "flarum/common/extend";
import UserControls from "flarum/forum/utils/UserControls";
import SessionDropdown from "flarum/forum/components/SessionDropdown";
import Button from "flarum/common/components/Button";
import LinkButton from "flarum/common/components/LinkButton";
import type User from "flarum/common/models/User";
import type ItemList from "flarum/common/utils/ItemList";
import type Mithril from "mithril";

import CoverEditorModal from "./components/CoverEditorModal";

const t = (key: string) =>
  app.translator.trans(`tryhackx-cover-studio.forum.${key}`);

export default function addCoverControls() {
  extend(
    UserControls,
    "userControls",
    (items: ItemList<Mithril.Children>, user: User) => {
      if (!user.canSetCover?.() && !user.coverLockedUntil?.()) return;

      items.add(
        "cover-studio",
        <Button
          icon="fas fa-panorama"
          onclick={() => app.modal.show(CoverEditorModal, { user })}
        >
          {t("controls.edit_cover")}
        </Button>
      );
    }
  );

  extend(
    SessionDropdown.prototype,
    "items",
    (items: ItemList<Mithril.Children>) => {
      if (!app.forum.attribute("tryhackx-cover-studio.can_moderate")) return;

      items.add(
        "cover-studio",
        <LinkButton
          icon="fas fa-panorama"
          href={app.route("cover-studio.recent")}
        >
          {t("recent.link")}
        </LinkButton>,
        -5
      );
    }
  );
}
