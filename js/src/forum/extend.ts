import Extend from "flarum/common/extenders";
import User from "flarum/common/models/User";

export default [
  new Extend.Routes().add(
    "cover-studio.recent",
    "/cover-studio/recent",
    () => import("./components/RecentCoversPage")
  ),

  new Extend.Model(User)
    .attribute<string | null>("coverUrl")
    .attribute<string | null>("coverThumbUrl")
    .attribute<number>("coverFocusX")
    .attribute<number>("coverFocusY")
    .attribute<number>("coverZoom")
    .attribute<number | null>("coverPhoneX")
    .attribute<number | null>("coverPhoneY")
    .attribute<number | null>("coverPhoneZoom")
    .attribute<string | null>("coverLockedUntil")
    .attribute<boolean>("canSetCover")
    .attribute<string | null>("avatarOriginalUrl")
    .attribute<number>("avatarFocusX")
    .attribute<number>("avatarFocusY")
    .attribute<number>("avatarZoom")
    .attribute<boolean>("canSetAvatarFocus"),
];
