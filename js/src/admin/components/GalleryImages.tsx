import app from "flarum/admin/app";
import Component from "flarum/common/Component";
import Icon from "flarum/common/components/Icon";
import Modal, { IInternalModalAttrs } from "flarum/common/components/Modal";
import extractText from "flarum/common/utils/extractText";

import SharedImagePicker from "./SharedImagePicker";
import { StoredImage, keepImages, storedImages } from "../images";

const LIMIT = 24;

const t = (key: string) =>
  app.translator.trans(`tryhackx-cover-studio.admin.gallery.${key}`);
const url = (id?: number | null) =>
  `${app.forum.attribute("apiUrl")}/cover-studio/gallery${id ? `/${id}` : ""}`;

class GalleryModal extends Modal<IInternalModalAttrs> {
  className() {
    return "CoverStudio-Modal Modal--large";
  }

  title() {
    return t("title");
  }

  content() {
    return (
      <div className="Modal-body">
        <p className="helpText">{t("choose")}</p>
        <SharedImagePicker
          disabled={this.loading}
          onselect={(fileId: string) => this.add(fileId)}
          onback={() => app.modal.close()}
        />
      </div>
    );
  }

  protected add(fileId: string) {
    this.loading = true;

    app
      .request<{ items: StoredImage[] }>({
        method: "POST",
        url: url(),
        body: { fileId },
      })
      .then(({ items }) => {
        keepImages("gallery", items);
        this.alertAttrs = { type: "success", content: t("added") };
      })
      .finally(this.loaded.bind(this));
  }
}

export default class GalleryImages extends Component {
  busy = false;

  view() {
    const images = storedImages("gallery");

    return (
      <div className="Form-group CoverStudio-images">
        <label>{t("label")}</label>
        <div className="helpText">{t("help")}</div>
        <div className="CoverStudio-images-row CoverStudio-images-row--cover">
          {images.map((image) => (
            <div className="CoverStudio-tile" key={image.id ?? image.url}>
              <img src={image.thumb || image.url} alt="" loading="lazy" />
              <button
                type="button"
                className="CoverStudio-tile-remove"
                title={extractText(t("remove"))}
                aria-label={extractText(t("remove"))}
                disabled={this.busy}
                onclick={() => this.remove(image)}
              >
                <Icon name="fas fa-times" />
              </button>
            </div>
          ))}
          {images.length < LIMIT && (
            <button
              type="button"
              className="CoverStudio-tile CoverStudio-tile--add"
              onclick={() => app.modal.show(GalleryModal)}
            >
              <Icon name="fas fa-plus" />
              {t("add")}
            </button>
          )}
        </div>
      </div>
    );
  }

  protected remove(image: StoredImage) {
    if (!confirm(extractText(t("remove_confirm")))) return;

    this.busy = true;

    app
      .request<{ items: StoredImage[] }>({
        method: "DELETE",
        url: url(image.id),
      })
      .then(({ items }) => keepImages("gallery", items))
      .finally(() => {
        this.busy = false;
        m.redraw();
      });
  }
}
