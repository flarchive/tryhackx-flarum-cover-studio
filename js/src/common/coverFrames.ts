const PHONE = 768;
const PHONE_RATIO = 390 / 215;
const DESKTOP_WIDTH = 1400;

export interface CoverFrame {
  name: "desktop" | "mobile";
  ratio: number;
}

export default function coverFrames(
  height: number,
  mobileHeight: number
): CoverFrame[] {
  const hero = document.querySelector(".UserHero");
  const measured = hero?.clientHeight
    ? hero.clientWidth / hero.clientHeight
    : 0;
  const onPhone = window.innerWidth < PHONE;
  const desktop: CoverFrame = {
    name: "desktop",
    ratio: (!onPhone && measured) || DESKTOP_WIDTH / (height || 220),
  };
  const mobile: CoverFrame = {
    name: "mobile",
    ratio:
      (onPhone && measured) ||
      Math.min(PHONE_RATIO, 390 / (mobileHeight || 160)),
  };

  return onPhone ? [mobile, desktop] : [desktop, mobile];
}
