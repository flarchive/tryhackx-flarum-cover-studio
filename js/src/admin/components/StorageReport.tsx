import app from "flarum/admin/app";
import Component from "flarum/common/Component";
import Button from "flarum/common/components/Button";
import LoadingIndicator from "flarum/common/components/LoadingIndicator";
import extractText from "flarum/common/utils/extractText";
import type Mithril from "mithril";

import { formatBytes } from "../../common/util";

interface UnusedFile {
  id: number;
  name: string;
  thumb: string;
  size: number;
  owner: string | null;
  createdAt: string;
}

interface Summary {
  covers: number;
  avatars: number;
  bytes: number;
}

const BATCH = 50;

const t = (key: string, params: Record<string, unknown> = {}) =>
  app.translator.trans(`tryhackx-cover-studio.admin.storage.${key}`, params);
const sum = (files: UnusedFile[]) =>
  formatBytes(files.reduce((bytes, file) => bytes + file.size, 0));

export default class StorageReport extends Component {
  summary: Summary | null = null;
  files: UnusedFile[] | null = null;
  chosen = new Set<number>();
  searching = false;
  deleting = false;

  oninit(vnode: Mithril.Vnode<{}, this>) {
    super.oninit(vnode);
    this.loadSummary();
  }

  view() {
    return (
      <div className="Form-group CoverStudio-Storage">
        <label>{t("label")}</label>
        {this.summary ? (
          <p>
            {t("summary", {
              covers: this.summary.covers,
              avatars: this.summary.avatars,
              size: formatBytes(this.summary.bytes),
            })}
          </p>
        ) : (
          <LoadingIndicator display="inline" />
        )}
        <div className="helpText">{t("help")}</div>
        {this.files ? this.list(this.files) : null}
        <div className="CoverStudio-Storage-buttons">
          <Button
            className="Button"
            icon="fas fa-search"
            loading={this.searching}
            disabled={this.deleting}
            onclick={() => this.search()}
          >
            {t("search")}
          </Button>
          {!!this.chosen.size && (
            <Button
              className="Button Button--danger"
              icon="fas fa-trash"
              loading={this.deleting}
              onclick={() => this.deleteChosen()}
            >
              {t("delete", { count: this.chosen.size })}
            </Button>
          )}
        </div>
      </div>
    );
  }

  protected list(files: UnusedFile[]): Mithril.Children {
    if (!files.length)
      return this.searching ? null : (
        <p className="CoverStudio-Storage-found">{t("none")}</p>
      );

    const all = files.length === this.chosen.size;

    return [
      <div className="CoverStudio-Storage-found">
        {t("found", { count: files.length, size: sum(files) })}
        <Button
          className="Button Button--link"
          onclick={() =>
            (this.chosen = new Set(all ? [] : files.map((file) => file.id)))
          }
        >
          {t(all ? "choose_none" : "choose_all")}
        </Button>
      </div>,
      <div className="CoverStudio-Storage-files">
        {files.map((file) => (
          <label
            key={file.id}
            className={this.chosen.has(file.id) ? "is-chosen" : ""}
          >
            <img src={file.thumb} alt="" loading="lazy" />
            <span>
              <input
                type="checkbox"
                checked={this.chosen.has(file.id)}
                onchange={() => this.toggle(file.id)}
              />{" "}
              {file.name}
            </span>
            <small>
              {file.owner || t("no_owner")},{" "}
              {new Date(file.createdAt).toLocaleDateString()},{" "}
              {formatBytes(file.size)}
            </small>
          </label>
        ))}
      </div>,
    ];
  }

  protected toggle(id: number) {
    if (!this.chosen.delete(id)) this.chosen.add(id);
  }

  protected request<T>(method: string, options: object = {}): Promise<T> {
    return app.request<T>({
      method,
      url: `${app.forum.attribute("apiUrl")}/cover-studio/storage`,
      ...options,
    } as any);
  }

  protected loadSummary() {
    this.request<Summary>("GET").then((summary) => {
      this.summary = summary;
      m.redraw();
    });
  }

  protected async search() {
    this.files = [];
    this.chosen.clear();
    this.searching = true;

    try {
      let after: number | null = 0;

      while (after !== null) {
        const page: { files: UnusedFile[]; next: number | null } =
          await this.request("GET", { params: { after } });

        this.files.push(...page.files);
        after = page.next;
        m.redraw();
      }
    } finally {
      this.searching = false;
      m.redraw();
    }
  }

  protected async deleteChosen() {
    if (!confirm(extractText(t("delete_confirm", { count: this.chosen.size }))))
      return;

    this.deleting = true;

    try {
      const ids = [...this.chosen];

      for (let i = 0; i < ids.length; i += BATCH) {
        const { deleted } = await this.request<{ deleted: number[] }>("POST", {
          body: { ids: ids.slice(i, i + BATCH) },
        });

        this.files = (this.files || []).filter(
          (file) => !deleted.includes(file.id)
        );
        deleted.forEach((id) => this.chosen.delete(id));
        m.redraw();
      }
    } finally {
      this.deleting = false;
      m.redraw();
    }
  }
}
