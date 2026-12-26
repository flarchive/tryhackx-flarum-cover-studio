import app from "flarum/admin/app";
import Component, { ComponentAttrs } from "flarum/common/Component";
import Button from "flarum/common/components/Button";
import LoadingIndicator from "flarum/common/components/LoadingIndicator";
import type Mithril from "mithril";

import { IMAGE_TYPES } from "../../common/util";

interface SharedFile {
  id: string;
  url: string;
  name: string;
}

export interface SharedImagePickerAttrs extends ComponentAttrs {
  disabled?: boolean;
  onselect: (fileId: string) => void;
  onback: () => void;
}

const PAGE = 50;
const MAX_EMPTY_PAGES = 5;

const t = (key: string) =>
  app.translator.trans(`tryhackx-cover-studio.admin.picker.${key}`);

export default class SharedImagePicker extends Component<SharedImagePickerAttrs> {
  files: SharedFile[] = [];
  offset = 0;
  more = true;
  loading = false;
  failed = false;

  oninit(vnode: Mithril.Vnode<SharedImagePickerAttrs, this>) {
    super.oninit(vnode);
    this.load();
  }

  view() {
    const { disabled, onselect, onback } = this.attrs;

    return (
      <div className="CoverStudio-SharedPicker">
        <div className="CoverStudio-SharedPicker-head">
          <Button
            className="Button Button--link"
            icon="fas fa-arrow-left"
            disabled={disabled}
            onclick={onback}
          >
            {t("back")}
          </Button>
        </div>
        {!!this.files.length && (
          <div className="CoverStudio-SharedPicker-grid">
            {this.files.map((file) => (
              <button
                type="button"
                key={file.id}
                className="CoverStudio-tile"
                title={file.name}
                disabled={disabled}
                onclick={() => onselect(file.id)}
              >
                <img src={file.url} alt={file.name} loading="lazy" />
              </button>
            ))}
          </div>
        )}
        <div className="CoverStudio-SharedPicker-state">{this.status()}</div>
      </div>
    );
  }

  protected status(): Mithril.Children {
    if (this.loading) return <LoadingIndicator />;
    if (this.failed)
      return app.translator.trans(
        "tryhackx-cover-studio.lib.editor.generic_error"
      );

    if (this.more) {
      return (
        <Button className="Button" onclick={() => this.load()}>
          {t("more")}
        </Button>
      );
    }

    return this.files.length ? null : t("empty");
  }

  protected load(emptyPages = 0): void {
    this.loading = true;
    this.failed = false;

    app
      .request<any>({
        method: "GET",
        url: `${app.forum.attribute("apiUrl")}/fof/upload/shared-files`,
        params: { page: { limit: PAGE, offset: this.offset } },
        errorHandler: () => {},
      })
      .then((response) => {
        const images = (response.data as any[])
          .filter(
            (file) =>
              IMAGE_TYPES.includes(file.attributes.type) &&
              file.attributes.url &&
              !file.attributes.isPrivateShared
          )
          .map((file) => ({
            id: String(file.id),
            url: String(file.attributes.url),
            name: String(file.attributes.baseName || ""),
          }));

        this.files.push(...images);
        this.offset += PAGE;
        this.more = !!response.links?.next;
        this.loading = false;

        if (!images.length && this.more && emptyPages < MAX_EMPTY_PAGES)
          this.load(emptyPages + 1);

        m.redraw();
      })
      .catch(() => {
        this.loading = false;
        this.failed = true;
        m.redraw();
      });
  }
}
