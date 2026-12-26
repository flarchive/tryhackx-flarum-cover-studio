import app from "flarum/forum/app";
import type User from "flarum/common/models/User";
import type Mithril from "mithril";

import FileManagerModal from "ext:fof/upload/forum/components/FileManagerModal";
import Uploader from "ext:fof/upload/forum/handler/Uploader";

import { IMAGE_TYPES } from "../common/util";

export function mediaPickerAvailable(user: User): boolean {
  const viewer = app.session.user;

  if (!viewer || !app.forum.attribute("tryhackx-cover-studio.media_picker"))
    return false;
  if (!("fof-upload" in flarum.extensions) || !FileManagerModal || !Uploader)
    return false;

  return (
    user === viewer || !!viewer.attribute("fof-upload-viewOthersMediaLibrary")
  );
}

export function openMediaPicker(
  user: User,
  onselect: (fileId: string) => void,
  onrefuse: (reason: Mithril.Children) => void
): void {
  app.modal.show(
    FileManagerModal,
    {
      uploader: new Uploader(),
      user,
      hideUser: user !== app.session.user,
      hideShared: true,
      multiSelect: false,
      restrictFileType: "image",
      onSelect: ([id]: string[]) => {
        if (!id) return;

        const file = app.store.getById("files", id) as
          | { type?: () => string }
          | undefined;

        if (file?.type && !IMAGE_TYPES.includes(file.type())) {
          onrefuse(
            app.translator.trans("tryhackx-cover-studio.lib.editor.wrong_type")
          );
        } else {
          onselect(id);
        }
      },
    },
    true
  );

  moveFocusOffUploadButton();
}

function moveFocusOffUploadButton(attempt = 0): void {
  setTimeout(() => {
    const dialog = document.querySelector<HTMLElement>(
      ".fof-file-manager-modal .Modal-content"
    );

    if (dialog && document.activeElement?.closest(".fof-modal-buttons")) {
      dialog.tabIndex = -1;
      dialog.focus({ preventScroll: true });
    } else if (attempt < 5) {
      moveFocusOffUploadButton(attempt + 1);
    }
  }, 150);
}
