import app from "flarum/forum/app";
import Page, { IPageAttrs } from "flarum/common/components/Page";
import PageStructure from "flarum/forum/components/PageStructure";
import IndexSidebar from "flarum/forum/components/IndexSidebar";
import Button from "flarum/common/components/Button";
import Link from "flarum/common/components/Link";
import LoadingIndicator from "flarum/common/components/LoadingIndicator";
import humanTime from "flarum/common/utils/humanTime";
import extractText from "flarum/common/utils/extractText";
import type Mithril from "mithril";

import FramedImage from "../../common/components/FramedImage";

interface RecentCover {
  id: string;
  slug: string;
  name: string;
  avatar: string | null;
  url: string;
  x: number;
  y: number;
  zoom: number;
  changedAt: string | null;
  canRemove: boolean;
}

const t = (key: string, params: Record<string, unknown> = {}) =>
  app.translator.trans(`tryhackx-cover-studio.forum.recent.${key}`, params);

export default class RecentCoversPage extends Page<IPageAttrs> {
  covers: RecentCover[] = [];
  next: number | null = 0;
  loading = false;
  failed = false;

  oninit(vnode: Mithril.Vnode<IPageAttrs, this>) {
    super.oninit(vnode);

    this.bodyClass = "App--coverStudio";
    app.setTitle(extractText(t("title")));
    app.history.push("cover-studio.recent", extractText(t("title")));
    this.load();
  }

  view() {
    return (
      <PageStructure
        className="CoverStudio-RecentPage"
        sidebar={() => <IndexSidebar />}
      >
        <h2>{t("title")}</h2>
        <p className="helpText">{t("help")}</p>
        <div className="CoverStudio-Recent">
          {this.covers.map((cover) => this.card(cover))}
        </div>
        <div className="CoverStudio-Recent-state">{this.status()}</div>
      </PageStructure>
    );
  }

  protected status(): Mithril.Children {
    if (this.loading) return <LoadingIndicator />;
    if (this.failed) return t("failed");

    if (this.next) {
      return (
        <Button className="Button" onclick={() => this.load()}>
          {t("more")}
        </Button>
      );
    }

    return this.covers.length ? null : t("empty");
  }

  protected card(cover: RecentCover): Mithril.Children {
    return (
      <article className="CoverStudio-Recent-card" key={cover.id}>
        <Link
          href={app.route("user", { username: cover.slug })}
          className="CoverStudio-Recent-image CoverStudio-frame"
          tabindex="-1"
          aria-hidden="true"
        >
          <FramedImage
            url={cover.url}
            x={cover.x}
            y={cover.y}
            zoom={cover.zoom}
            lazy
          />
        </Link>
        <div className="CoverStudio-Recent-info">
          {cover.avatar ? (
            <img className="Avatar" src={cover.avatar} alt="" loading="lazy" />
          ) : (
            <span className="Avatar">{cover.name.charAt(0).toUpperCase()}</span>
          )}
          <div className="CoverStudio-Recent-who">
            <Link href={app.route("user", { username: cover.slug })}>
              {cover.name}
            </Link>
            {!!cover.changedAt && <span>{humanTime(cover.changedAt)}</span>}
          </div>
          {cover.canRemove && (
            <Button
              className="Button"
              icon="fas fa-pen"
              onclick={() => this.open(cover)}
            >
              {t("open")}
            </Button>
          )}
        </div>
      </article>
    );
  }

  protected async open(cover: RecentCover) {
    const [user, { default: CoverEditorModal }] = await Promise.all([
      app.store.find("users", cover.id),
      import("./CoverEditorModal"),
    ]);
    const before = (user as any).coverUrl();

    app.modal.show(CoverEditorModal as any, {
      user,
      onhide: () => {
        if ((user as any).coverUrl() !== before)
          this.covers = this.covers.filter((other) => other.id !== cover.id);
      },
    });
  }

  protected load() {
    this.loading = true;
    this.failed = false;

    app
      .request<{ covers: RecentCover[]; next: number | null }>({
        method: "GET",
        url: `${app.forum.attribute("apiUrl")}/cover-studio/recent`,
        params: { offset: this.next || 0 },
        errorHandler: () => {},
      })
      .then(({ covers, next }) => {
        this.covers.push(
          ...covers.filter(
            (cover) => !this.covers.some((other) => other.id === cover.id)
          )
        );
        this.next = next;
      })
      .catch(() => (this.failed = true))
      .then(() => {
        this.loading = false;
        m.redraw();
      });
  }
}
