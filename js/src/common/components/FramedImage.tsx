import Component, { ComponentAttrs } from "flarum/common/Component";
import { clampFocus, clampZoom } from "../util";

export interface FramePosition {
  x: number;
  y: number;
  zoom: number;
}

export interface FramedImageAttrs extends ComponentAttrs, FramePosition {
  url: string;
  phone?: FramePosition | null;
  alt?: string;
  lazy?: boolean;
  onready?: (width: number, height: number) => void;
  onfail?: () => void;
}

function variables(
  prefix: string,
  position: FramePosition
): Record<string, string> {
  return {
    [`--${prefix}x`]: String(clampFocus(position.x) / 100),
    [`--${prefix}y`]: String(clampFocus(position.y) / 100),
    [`--${prefix}zoom`]: String(clampZoom(position.zoom)),
  };
}

export default class FramedImage extends Component<FramedImageAttrs> {
  view() {
    const { url, alt, lazy, phone, onfail } = this.attrs;
    const pulledBack =
      clampZoom(this.attrs.zoom) < 1 || (phone && clampZoom(phone.zoom) < 1);

    return [
      pulledBack && (
        <img
          className="CoverStudio-frame-blur"
          src={url}
          alt=""
          aria-hidden="true"
          draggable="false"
        />
      ),
      <img
        className="CoverStudio-frame-image"
        src={url}
        alt={alt || ""}
        draggable="false"
        decoding="async"
        loading={lazy ? "lazy" : undefined}
        style={{
          ...variables("cs-", this.attrs),
          ...(phone ? variables("cs-phone-", phone) : {}),
        }}
        onload={(e: Event) => {
          const img = e.target as HTMLImageElement;

          if (!img.naturalWidth || !img.naturalHeight) return;

          img.style.setProperty(
            "--cs-ratio",
            String(img.naturalWidth / img.naturalHeight)
          );
          this.attrs.onready?.(img.naturalWidth, img.naturalHeight);
        }}
        onerror={onfail ? () => onfail() : undefined}
      />,
    ];
  }
}
