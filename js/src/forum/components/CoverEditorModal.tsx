import app from "flarum/forum/app";
import Button from "flarum/common/components/Button";
import Switch from "flarum/common/components/Switch";
import extractText from "flarum/common/utils/extractText";
import type { IInternalModalAttrs } from "flarum/common/components/Modal";
import type { ApiPayloadSingle } from "flarum/common/Store";
import type User from "flarum/common/models/User";
import type Mithril from "mithril";

import ImageEditorModal, {
  CENTER,
  EditorPosition,
} from "../../common/components/ImageEditorModal";
import coverFrames, { CoverFrame } from "../../common/coverFrames";
import { mediaPickerAvailable, openMediaPicker } from "../mediaPicker";

interface CoverEditorModalAttrs extends IInternalModalAttrs {
  user: User;
}

interface GalleryImage {
  id: number;
  thumb: string;
}

const LOCKS = { none: 0, week: 7, forever: -1 };

const t = (key: string, params: Record<string, unknown> = {}) =>
  app.translator.trans(`tryhackx-cover-studio.forum.editor.${key}`, params);
const setting = <T,>(name: string) =>
  app.forum.attribute<T>(`tryhackx-cover-studio.${name}`);

export function lockedUntil(user: User): Mithril.Children {
  const until = user.coverLockedUntil?.();

  if (!until) return null;

  return new Date(until).getFullYear() > 9000
    ? t("locked_forever")
    : t("locked_until", { date: new Date(until).toLocaleDateString() });
}

export default class CoverEditorModal extends ImageEditorModal<CoverEditorModalAttrs> {
  phone: EditorPosition | null = null;
  removing = false;
  lock: keyof typeof LOCKS = "week";

  className() {
    return "CoverStudio-Modal Modal--large";
  }

  title() {
    return t("title");
  }

  protected get own() {
    return this.attrs.user === app.session.user;
  }

  protected endpoint() {
    return `/users/${this.attrs.user.id()}/cover-studio`;
  }

  protected fieldName() {
    return "cover";
  }

  protected maxSize() {
    return Number(setting("max_size")) || 2048;
  }

  protected imageUrl() {
    return this.attrs.user.coverThumbUrl() || this.attrs.user.coverUrl() || "";
  }

  protected storedPosition(): EditorPosition {
    const user = this.attrs.user;

    return {
      focusX: Number(user.coverFocusX() ?? 50),
      focusY: Number(user.coverFocusY() ?? 50),
      zoom: Number(user.coverZoom() ?? 1),
    };
  }

  protected storedPhone(): EditorPosition | null {
    const user = this.attrs.user;

    if (user.coverPhoneX() === null || user.coverPhoneX() === undefined)
      return null;

    return {
      focusX: Number(user.coverPhoneX()),
      focusY: Number(user.coverPhoneY()),
      zoom: Number(user.coverPhoneZoom() ?? 1),
    };
  }

  protected sync() {
    super.sync();
    this.phone = this.storedPhone();
    this.removing = false;
  }

  protected get dirty() {
    return (
      this.differs(this.storedPosition(), this.position) ||
      this.differs(this.storedPhone(), this.phone)
    );
  }

  protected savedValues() {
    return { ...this.position, phone: this.phone };
  }

  protected applyResponse(response: unknown) {
    app.store.pushPayload(response as ApiPayloadSingle);
  }

  protected emptyText() {
    return t("empty_hint");
  }

  protected frames() {
    return coverFrames(
      Number(setting("cover_height")),
      Number(setting("cover_height_mobile"))
    );
  }

  protected framePosition(frame: CoverFrame | null) {
    return (frame?.name === "mobile" && this.phone) || this.position;
  }

  protected moveFrame(
    frame: CoverFrame | null,
    change: Partial<EditorPosition>
  ) {
    if (frame?.name === "mobile" && this.phone)
      this.phone = this.limited(this.phone, change);
    else super.moveFrame(frame, change);
  }

  protected frameTools(frame: CoverFrame) {
    if (frame.name !== "mobile" || (!setting("phone_position") && !this.phone))
      return null;

    return [
      <Switch
        state={!!this.phone}
        disabled={this.loading}
        onchange={(on: boolean) =>
          (this.phone = on ? { ...this.position } : null)
        }
      >
        {t("phone_separately")}
      </Switch>,
      !!this.phone && this.zoomControl(frame),
    ];
  }

  content(): Mithril.Children {
    if (this.own && !this.attrs.user.canSetCover()) {
      return (
        <div className="Modal-body CoverStudio-Editor">
          <p className="CoverStudio-Editor-locked">
            {t("locked")} {lockedUntil(this.attrs.user)}
          </p>
        </div>
      );
    }

    return super.content();
  }

  protected extras(): Mithril.Children {
    return [
      this.removing && this.removalForm(),
      !this.own && this.lockInfo(),
      this.gallery(),
    ];
  }

  protected gallery(): Mithril.Children {
    const images = setting<GalleryImage[]>("gallery") || [];

    if (!images.length) return null;

    return (
      <div className="CoverStudio-Gallery">
        <h4>{t("gallery")}</h4>
        <div className="CoverStudio-Gallery-images">
          {images.map((image, i) => (
            <button
              type="button"
              key={image.id}
              className="CoverStudio-Gallery-image"
              aria-label={extractText(t("gallery_image", { number: i + 1 }))}
              disabled={this.loading}
              onclick={() =>
                this.request("POST", { galleryId: image.id, ...CENTER })
              }
            >
              <img src={image.thumb} alt="" loading="lazy" />
            </button>
          ))}
        </div>
      </div>
    );
  }

  protected lockInfo(): Mithril.Children {
    const until = lockedUntil(this.attrs.user);

    if (!until) return null;

    return (
      <p className="CoverStudio-Editor-locked">
        {until}{" "}
        <Button
          className="Button Button--link"
          disabled={this.loading}
          onclick={() => this.unlock()}
        >
          {t("unlock")}
        </Button>
      </p>
    );
  }

  protected unlock() {
    this.loading = true;

    app
      .request<unknown>({
        method: "DELETE",
        url: `${app.forum.attribute("apiUrl")}${this.endpoint()}/lock`,
      })
      .then((response) => this.applyResponse(response))
      .finally(this.loaded.bind(this));
  }

  protected removalForm(): Mithril.Children {
    return (
      <fieldset className="CoverStudio-Editor-removal">
        <legend>{t("allow_new")}</legend>
        {(Object.keys(LOCKS) as (keyof typeof LOCKS)[]).map((name) => (
          <label className="checkbox">
            <input
              type="radio"
              name="CoverStudio-lock"
              checked={this.lock === name}
              onchange={() => (this.lock = name)}
            />{" "}
            {t(`allow_${name}`)}
          </label>
        ))}
        <div className="CoverStudio-Editor-removalButtons">
          <Button
            className="Button Button--danger"
            loading={this.loading}
            onclick={() =>
              this.request("DELETE", { lockDays: LOCKS[this.lock] })
            }
          >
            {t("take_down")}
          </Button>
          <Button
            className="Button"
            disabled={this.loading}
            onclick={() => (this.removing = false)}
          >
            {t("cancel")}
          </Button>
        </div>
      </fieldset>
    );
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
          {t("media_button")}
        </Button>,
        50
      );
    }

    if (user.coverUrl() && !this.removing) {
      items.add(
        "remove",
        this.removeButton(() =>
          this.own ? this.remove(t("remove_confirm")) : (this.removing = true)
        ),
        10
      );
    }

    return items;
  }
}
