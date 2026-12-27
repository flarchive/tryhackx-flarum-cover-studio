import app from "flarum/forum/app";
import { override } from "flarum/common/extend";
import Avatar from "flarum/common/components/Avatar";
import classList from "flarum/common/utils/classList";
import type User from "flarum/common/models/User";
import type Mithril from "mithril";

import FramedImage, { FramePosition } from "../common/components/FramedImage";

interface DefaultAvatar extends FramePosition {
  url: string;
  srcset?: string;
}

let failed = "";

export default function applyDefaultAvatar() {
  override(
    Avatar.prototype,
    "view",
    function (
      original: any,
      vnode: Mithril.Vnode<{ user?: User | null }>
    ): Mithril.Children {
      const user = vnode.attrs.user;
      const image =
        user && !user.avatarUrl()
          ? app.forum.attribute<DefaultAvatar | null>(
              "tryhackx-cover-studio.default_avatar"
            )
          : null;

      if (!image || image.url === failed) return original(vnode);

      const {
        user: _user,
        loading,
        alt,
        title,
        ...attrs
      } = vnode.attrs as Record<string, any>;
      const name = alt || user!.displayName() || "?";
      const fail = () => {
        failed = image.url;
        m.redraw();
      };

      if (image.srcset) {
        return (
          <img
            {...attrs}
            {...(title ? { title } : {})}
            className={classList("Avatar", attrs.className)}
            src={image.url}
            srcSet={image.srcset}
            alt={name}
            loading={loading || "lazy"}
            onerror={fail}
          />
        );
      }

      return (
        <span
          {...attrs}
          {...(title ? { title } : {})}
          className={classList(
            "Avatar",
            "CoverStudio-frame",
            "CoverStudio-defaultAvatar",
            attrs.className
          )}
        >
          <FramedImage
            url={image.url}
            alt={name}
            x={image.x}
            y={image.y}
            zoom={image.zoom}
            onfail={fail}
          />
        </span>
      );
    }
  );
}
