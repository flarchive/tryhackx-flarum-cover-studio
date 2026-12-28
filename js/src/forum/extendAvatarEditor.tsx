import app from "flarum/forum/app";
import { extend, override } from "flarum/common/extend";
import AvatarEditor from "flarum/forum/components/AvatarEditor";
import Button from "flarum/common/components/Button";
import type User from "flarum/common/models/User";
import type ItemList from "flarum/common/utils/ItemList";
import type Mithril from "mithril";

import AvatarFocusModal from "./components/AvatarFocusModal";
import shrinkPhoto from "../common/shrinkPhoto";
import { IMAGE_TYPES, formatBytes } from "../common/util";

const setting = <T,>(name: string) =>
  app.forum.attribute<T>(`tryhackx-cover-studio.${name}`);
const tr = (key: string, params: Record<string, string> = {}) =>
  app.translator.trans(`tryhackx-cover-studio.lib.editor.${key}`, params);

const userOf = (editor: AvatarEditor) => (editor.attrs as { user?: User }).user;
const active = (user: User | undefined): boolean =>
  !!setting("avatar_focus") && !!user?.canSetAvatarFocus?.();

export default function extendAvatarEditor() {
  extend(
    AvatarEditor.prototype,
    "controlItems",
    function (this: AvatarEditor, items: ItemList<Mithril.Children>) {
      const user = userOf(this);

      if (!active(user)) return;

      items.add(
        "cover-studio-focus",
        <Button
          icon="fas fa-crosshairs"
          onclick={() => app.modal.show(AvatarFocusModal, { user })}
        >
          {app.translator.trans(
            "tryhackx-cover-studio.forum.avatar.adjust_button"
          )}
        </Button>,
        -5
      );
    }
  );

  override(
    AvatarEditor.prototype,
    "openPicker",
    function (this: AvatarEditor, original: any) {
      const user = userOf(this);

      return active(user)
        ? app.modal.show(AvatarFocusModal, { user })
        : original();
    }
  );

  override(
    AvatarEditor.prototype,
    "upload",
    function (this: AvatarEditor, original: any, chosen: File) {
      const user = userOf(this);

      if (!active(user)) return original(chosen);

      const self = this as unknown as {
        loading: boolean;
        success: (response: unknown) => void;
        failure: (response: unknown) => void;
      };

      if (self.loading || !(chosen instanceof Blob)) return;

      if (!IMAGE_TYPES.includes(chosen.type)) {
        app.alerts.show({ type: "error" }, tr("wrong_type"));
        return;
      }

      const limit = (Number(setting("avatar_max_size")) || 2048) * 1024;

      self.loading = true;
      m.redraw();

      (setting("shrink_photos")
        ? shrinkPhoto(chosen, limit)
        : Promise.resolve(chosen)
      ).then((file) => {
        if (file.size > limit) {
          self.loading = false;
          app.alerts.show(
            { type: "error" },
            tr("too_large", {
              size: formatBytes(file.size),
              max: formatBytes(limit),
            })
          );
          m.redraw();
          return;
        }

        const body = new FormData();

        body.append("avatar", file);
        body.append("focusX", "50");
        body.append("focusY", "50");

        return app
          .request({
            method: "POST",
            url: `${app.forum.attribute(
              "apiUrl"
            )}/users/${user!.id()}/cover-studio/avatar`,
            serialize: (raw: FormData) => raw,
            body,
          })
          .then(self.success.bind(self), self.failure.bind(self));
      });
    }
  );
}
