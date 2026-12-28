import app from "flarum/forum/app";
import Button from "flarum/common/components/Button";
import type { IInternalModalAttrs } from "flarum/common/components/Modal";
import type { ApiPayloadSingle } from "flarum/common/Store";
import type User from "flarum/common/models/User";

import ImageEditorModal, {
  EditorPosition,
} from "../../common/components/ImageEditorModal";
import { ZOOM_MAX } from "../../common/util";
import { mediaPickerAvailable, openMediaPicker } from "../mediaPicker";

const AVATAR_SIZE = 100;

interface AvatarFocusModalAttrs extends IInternalModalAttrs {
  user: User;
}

export default class AvatarFocusModal extends ImageEditorModal<AvatarFocusModalAttrs> {
  className() {
    return "CoverStudio-Modal Modal--small";
  }

  title() {
    return app.translator.trans("tryhackx-cover-studio.forum.avatar.title");
  }

  protected endpoint() {
    return `/users/${this.attrs.user.id()}/cover-studio/avatar`;
  }

  protected fieldName() {
    return "avatar";
  }

  protected imageUrl() {
    return this.attrs.user.avatarOriginalUrl() || "";
  }

  protected storedPosition(): EditorPosition {
    const user = this.attrs.user;

    return {
      focusX: Number(user.avatarFocusX() ?? 50),
      focusY: Number(user.avatarFocusY() ?? 50),
      zoom: Number(user.avatarZoom() ?? 1),
    };
  }

  protected applyResponse(response: unknown) {
    app.store.pushPayload(response as ApiPayloadSingle);
    delete (this.attrs.user as unknown as { avatarColor?: unknown })
      .avatarColor;
  }

  protected onImageReady(width: number, height: number) {
    this.maxZoom = Math.max(
      1,
      Math.min(ZOOM_MAX, Math.min(width, height) / AVATAR_SIZE)
    );
  }

  protected emptyText() {
    return app.translator.trans(
      "tryhackx-cover-studio.forum.avatar.no_original"
    );
  }

  protected maxSize() {
    return (
      Number(app.forum.attribute("tryhackx-cover-studio.avatar_max_size")) ||
      2048
    );
  }

  protected hint() {
    return [
      app.translator.trans("tryhackx-cover-studio.forum.avatar.hint"),
      " ",
      super.hint(),
    ];
  }

  protected actionItems() {
    const items = super.actionItems();
    const user = this.attrs.user;

    if (mediaPickerAvailable(user)) {
      items.add(
        "media",
        <Button
          className="Button"
          icon="fas fa-photo-video"
          disabled={this.loading}
          onclick={() =>
            openMediaPicker(
              user,
              this.useFile.bind(this),
              this.complain.bind(this)
            )
          }
        >
          {app.translator.trans(
            "tryhackx-cover-studio.forum.editor.media_button"
          )}
        </Button>,
        50
      );
    }

    return items;
  }
}
