import app from "flarum/admin/app";
import Component, { ComponentAttrs } from "flarum/common/Component";
import Icon from "flarum/common/components/Icon";
import extractText from "flarum/common/utils/extractText";

import DefaultImageModal from "./DefaultImageModal";
import FramedImage from "../../common/components/FramedImage";
import { storedImages } from "../images";

export interface DefaultImagesAttrs extends ComponentAttrs {
  kind: "cover" | "avatar";
}

const LIMITS = { cover: 6, avatar: 1 };

const t = (key: string, params: Record<string, unknown> = {}) =>
  app.translator.trans(`tryhackx-cover-studio.admin.${key}`, params);

export default class DefaultImages extends Component<DefaultImagesAttrs> {
  view() {
    const { kind } = this.attrs;
    const images = storedImages(
      kind === "cover" ? "default_covers" : "default_avatars"
    );
    const edit = (item: number | null) =>
      app.modal.show(DefaultImageModal, { kind, item });

    return (
      <div className="Form-group CoverStudio-images">
        <label>{t(`default_${kind}_label`)}</label>
        <div className="helpText">{t(`default_${kind}_help`)}</div>
        <div
          className={`CoverStudio-images-row CoverStudio-images-row--${kind}`}
        >
          {images.map((image, i) => (
            <button
              type="button"
              className="CoverStudio-frame CoverStudio-tile"
              aria-label={extractText(t("default.change_button"))}
              onclick={() => edit(i)}
            >
              <FramedImage
                key={image.url}
                url={image.thumb || image.url}
                x={image.x}
                y={image.y}
                zoom={image.zoom}
              />
            </button>
          ))}
          {images.length < LIMITS[kind] && (
            <button
              type="button"
              className="CoverStudio-tile CoverStudio-tile--add"
              onclick={() => edit(null)}
            >
              <Icon name="fas fa-plus" />
              {t(images.length ? "default.add_button" : "default.set_button")}
            </button>
          )}
        </div>
      </div>
    );
  }
}
