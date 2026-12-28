import app from "flarum/admin/app";
import Button from "flarum/common/components/Button";
import type { IInternalModalAttrs } from "flarum/common/components/Modal";
import type Mithril from "mithril";

import ImageEditorModal, {
  CENTER,
  EditorPosition,
} from "../../common/components/ImageEditorModal";
import coverFrames from "../../common/coverFrames";
import { ZOOM_MAX } from "../../common/util";
import SharedImagePicker from "./SharedImagePicker";
import { StoredImage, keepImages, storedImages } from "../images";

export interface DefaultImageModalAttrs extends IInternalModalAttrs {
  kind: "cover" | "avatar";
  item: number | null;
}

const t = (key: string) =>
  app.translator.trans(`tryhackx-cover-studio.admin.default.${key}`);

export default class DefaultImageModal extends ImageEditorModal<DefaultImageModalAttrs> {
  picking = false;
  item: number | null = null;

  oninit(vnode: Mithril.Vnode<DefaultImageModalAttrs, this>) {
    this.item = vnode.attrs.item;
    super.oninit(vnode);
  }

  className() {
    return `CoverStudio-Modal ${
      this.attrs.kind === "avatar" ? "Modal--small" : "Modal--large"
    }`;
  }

  title() {
    return t(`${this.attrs.kind}_title`);
  }

  protected get list() {
    return this.attrs.kind === "cover"
      ? ("default_covers" as const)
      : ("default_avatars" as const);
  }

  protected get image(): StoredImage | undefined {
    return this.item === null ? undefined : storedImages(this.list)[this.item];
  }

  protected endpoint() {
    return `/cover-studio/default/${this.attrs.kind}`;
  }

  protected fieldName() {
    return "image";
  }

  protected maxSize() {
    return (
      Number(app.forum.attribute("tryhackx-cover-studio.max_size")) || 2048
    );
  }

  protected imageUrl() {
    return this.image?.url || "";
  }

  protected storedPosition(): EditorPosition {
    return this.image
      ? { focusX: this.image.x, focusY: this.image.y, zoom: this.image.zoom }
      : { ...CENTER };
  }

  protected applyResponse(response: unknown) {
    const { items } = response as { items: StoredImage[] };
    const had = storedImages(this.list).length;

    keepImages(this.list, items);

    if (this.item === null && items.length > had) this.item = items.length - 1;
    if (items.length < had) this.item = null;
    if (this.attrs.kind === "avatar") this.item = items.length ? 0 : null;

    this.picking = false;
  }

  protected frames() {
    const height = (name: string) =>
      Number(app.data.settings[`tryhackx-cover-studio.${name}`]);

    return this.attrs.kind === "avatar"
      ? null
      : coverFrames(height("cover_height"), height("cover_height_mobile"));
  }

  protected onImageReady(width: number, height: number) {
    if (this.attrs.kind === "avatar")
      this.maxZoom = Math.max(
        1,
        Math.min(ZOOM_MAX, Math.min(width, height) / 100)
      );
  }

  protected emptyText() {
    return t(`${this.attrs.kind}_empty`);
  }

  protected actionItems() {
    const items = super.actionItems();

    items.add(
      "media",
      <Button
        className="Button"
        icon="fas fa-photo-video"
        disabled={this.loading}
        onclick={() => (this.picking = true)}
      >
        {t("media_button")}
      </Button>,
      50
    );

    if (this.image)
      items.add(
        "remove",
        this.removeButton(() => this.remove(t("remove_confirm"))),
        10
      );

    return items;
  }

  content(): Mithril.Children {
    if (!this.picking) return super.content();

    return (
      <div className="Modal-body CoverStudio-Editor">
        <SharedImagePicker
          disabled={this.loading}
          onselect={this.useFile.bind(this)}
          onback={() => (this.picking = false)}
        />
      </div>
    );
  }

  protected request(
    method: string,
    body: Record<string, unknown> | FormData = {}
  ) {
    if (this.item !== null) {
      if (body instanceof FormData) body.append("item", String(this.item));
      else body = { ...body, item: this.item };
    }

    super.request(method, body);
  }
}
