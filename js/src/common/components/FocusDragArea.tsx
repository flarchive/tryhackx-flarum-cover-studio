import app from "flarum/common/app";
import Component, { ComponentAttrs } from "flarum/common/Component";
import Button from "flarum/common/components/Button";
import LoadingIndicator from "flarum/common/components/LoadingIndicator";
import extractText from "flarum/common/utils/extractText";
import FramedImage from "./FramedImage";
import { clampFocus } from "../util";

const t = (key: string) =>
  app.translator.trans(`tryhackx-cover-studio.lib.editor.${key}`);

interface Point {
  x: number;
  y: number;
}

export interface FocusDragAreaAttrs extends ComponentAttrs {
  url: string;
  focusX: number;
  focusY: number;
  zoom: number;
  circle?: boolean;
  ratio?: number;
  label?: string;
  disabled?: boolean;
  onchange: (x: number, y: number) => void;
  onzoom: (zoom: number) => void;
  onready?: (width: number, height: number) => void;
}

export default class FocusDragArea extends Component<FocusDragAreaAttrs> {
  protected natural = { width: 0, height: 0 };
  protected phase: "loading" | "ready" | "failed" = "loading";
  protected lastUrl = "";
  protected attempt = 0;
  protected pointers = new Map<number, Point>();
  protected start = {
    center: { x: 0, y: 0 },
    focus: { x: 50, y: 50 },
    distance: 0,
    zoom: 1,
  };
  protected wheel = 0;

  view() {
    const { url, circle, ratio, disabled, label } = this.attrs;

    if (url !== this.lastUrl) {
      this.lastUrl = url;
      this.phase = "loading";
      this.attempt = 0;
    }

    return (
      <div
        className={
          "CoverStudio-FocusArea CoverStudio-frame" +
          (circle ? " CoverStudio-FocusArea--circle" : "") +
          (this.pointers.size ? " is-dragging" : "")
        }
        style={!circle && ratio ? { aspectRatio: String(ratio) } : undefined}
        tabindex={disabled ? "-1" : "0"}
        role="application"
        aria-label={extractText([label, " ", t("drag_aria")])}
        aria-disabled={disabled ? "true" : undefined}
        onpointerdown={this.onPointerDown.bind(this)}
        onpointermove={this.onPointerMove.bind(this)}
        onpointerup={this.onPointerUp.bind(this)}
        onpointercancel={this.onPointerUp.bind(this)}
        onkeydown={this.onKeyDown.bind(this)}
        onwheel={this.onWheel.bind(this)}
      >
        <FramedImage
          key={`${url}#${this.attempt}`}
          url={url}
          x={this.attrs.focusX}
          y={this.attrs.focusY}
          zoom={this.attrs.zoom}
          onready={(width: number, height: number) => {
            this.natural = { width, height };
            this.phase = "ready";
            this.attrs.onready?.(width, height);
            m.redraw();
          }}
          onfail={() => {
            this.phase = "failed";
            m.redraw();
          }}
        />
        <div key="chrome" className="CoverStudio-FocusArea-chrome">
          {this.phase === "loading" && (
            <div className="CoverStudio-FocusArea-state" aria-hidden="true">
              <LoadingIndicator />
            </div>
          )}
          {this.phase === "failed" && (
            <div className="CoverStudio-FocusArea-state" role="alert">
              <span>{t("image_failed")}</span>
              <Button
                className="Button Button--link"
                onclick={() => {
                  this.phase = "loading";
                  this.attempt++;
                }}
              >
                {t("retry")}
              </Button>
            </div>
          )}
          {circle && (
            <div className="CoverStudio-FocusArea-mask" aria-hidden="true" />
          )}
          <div className="CoverStudio-FocusArea-grid" aria-hidden="true" />
        </div>
      </div>
    );
  }

  protected range(): Point {
    const box = this.element.getBoundingClientRect();
    const { width, height } = this.natural;

    if (!width || !height) return { x: 0, y: 0 };

    const scale =
      Math.max(box.width / width, box.height / height) * this.attrs.zoom;

    return { x: width * scale - box.width, y: height * scale - box.height };
  }

  protected beginGesture() {
    const points = [...this.pointers.values()];
    const [a, b] = points;

    this.start = {
      center: b
        ? { x: (a.x + b.x) / 2, y: (a.y + b.y) / 2 }
        : { ...(a || { x: 0, y: 0 }) },
      focus: { x: this.attrs.focusX, y: this.attrs.focusY },
      distance: b ? Math.hypot(a.x - b.x, a.y - b.y) : 0,
      zoom: this.attrs.zoom,
    };
  }

  protected onPointerDown(e: PointerEvent) {
    const target = e.target as HTMLElement;

    if (
      this.attrs.disabled ||
      this.phase !== "ready" ||
      target.closest("button")
    )
      return;
    if (e.pointerType === "mouse" && e.button !== 0) return;
    if (this.pointers.size === 2) return;

    const area = this.element as HTMLElement;

    e.preventDefault();
    area.focus({ preventScroll: true });
    area.setPointerCapture(e.pointerId);
    this.pointers.set(e.pointerId, { x: e.clientX, y: e.clientY });
    this.beginGesture();
  }

  protected onPointerMove(e: PointerEvent & { redraw?: boolean }) {
    if (!this.pointers.has(e.pointerId)) {
      e.redraw = false;
      return;
    }

    this.pointers.set(e.pointerId, { x: e.clientX, y: e.clientY });

    const [a, b] = [...this.pointers.values()];

    if (b && this.start.distance) {
      this.attrs.onzoom(
        (this.start.zoom * Math.hypot(a.x - b.x, a.y - b.y)) /
          this.start.distance
      );
      return;
    }

    const range = this.range();
    const x =
      Math.abs(range.x) > 1
        ? this.start.focus.x - ((a.x - this.start.center.x) / range.x) * 100
        : this.start.focus.x;
    const y =
      Math.abs(range.y) > 1
        ? this.start.focus.y - ((a.y - this.start.center.y) / range.y) * 100
        : this.start.focus.y;

    this.attrs.onchange(clampFocus(x), clampFocus(y));
  }

  protected onPointerUp(e: PointerEvent) {
    if (this.pointers.delete(e.pointerId)) this.beginGesture();
  }

  protected onWheel(e: WheelEvent) {
    if (this.attrs.disabled || !e.deltaY) return;

    e.preventDefault();

    this.wheel +=
      e.deltaY * (e.deltaMode === 1 ? 16 : e.deltaMode === 2 ? 100 : 1);

    if (Math.abs(this.wheel) < 10) return;

    const delta = Math.max(-100, Math.min(100, this.wheel));

    this.wheel = 0;
    this.attrs.onzoom(this.attrs.zoom * Math.exp(-delta * 0.002));
  }

  protected onKeyDown(e: KeyboardEvent) {
    if (this.attrs.disabled) return;

    const step = e.shiftKey ? 10 : 2;
    const { focusX, focusY, zoom } = this.attrs;
    const actions: Record<string, () => void> = {
      ArrowLeft: () => this.attrs.onchange(clampFocus(focusX - step), focusY),
      ArrowRight: () => this.attrs.onchange(clampFocus(focusX + step), focusY),
      ArrowUp: () => this.attrs.onchange(focusX, clampFocus(focusY - step)),
      ArrowDown: () => this.attrs.onchange(focusX, clampFocus(focusY + step)),
      "+": () => this.attrs.onzoom(zoom + 0.1),
      "=": () => this.attrs.onzoom(zoom + 0.1),
      "-": () => this.attrs.onzoom(zoom - 0.1),
      _: () => this.attrs.onzoom(zoom - 0.1),
    };

    if (!actions[e.key] || e.ctrlKey || e.metaKey || e.altKey) return;

    e.preventDefault();
    actions[e.key]();
  }
}
