const SIDES = [2400, 1800, 1300];
const QUALITY = 0.86;

async function isAnimatedWebp(file: File): Promise<boolean> {
  if (file.type !== "image/webp") return false;

  const head = new Uint8Array(await file.slice(0, 21).arrayBuffer());

  return (
    String.fromCharCode(...head.slice(12, 16)) === "VP8X" &&
    (head[20] & 2) !== 0
  );
}

function encode(canvas: HTMLCanvasElement, type: string): Promise<Blob | null> {
  return new Promise((resolve) =>
    canvas.toBlob(
      (blob) => resolve(blob?.type === type ? blob : null),
      type,
      QUALITY
    )
  );
}

async function draw(
  bitmap: ImageBitmap,
  side: number,
  fallback: string
): Promise<Blob | null> {
  const scale = Math.min(1, side / Math.max(bitmap.width, bitmap.height));
  const canvas = document.createElement("canvas");

  canvas.width = Math.max(1, Math.round(bitmap.width * scale));
  canvas.height = Math.max(1, Math.round(bitmap.height * scale));

  const context = canvas.getContext("2d");

  if (!context) return null;

  context.imageSmoothingQuality = "high";
  context.drawImage(bitmap, 0, 0, canvas.width, canvas.height);

  return (
    (await encode(canvas, "image/webp")) || (await encode(canvas, fallback))
  );
}

export default async function shrinkPhoto(
  file: File,
  limit: number
): Promise<File> {
  if (!["image/jpeg", "image/png", "image/webp"].includes(file.type))
    return file;

  try {
    if (await isAnimatedWebp(file)) return file;

    const bitmap = await createImageBitmap(file, {
      imageOrientation: "from-image",
    } as object);

    if (Math.max(bitmap.width, bitmap.height) <= SIDES[0] && file.size <= limit)
      return file;

    let best: Blob | null = null;

    for (const side of SIDES) {
      best = await draw(
        bitmap,
        side,
        file.type === "image/png" ? "image/png" : "image/jpeg"
      );

      if (!best || best.size <= limit) break;
    }

    bitmap.close();

    if (!best || best.size >= file.size) return file;

    return new File(
      [best],
      file.name.replace(/\.[^.]*$/, "") +
        "." +
        best.type.replace("image/", "").replace("jpeg", "jpg"),
      { type: best.type }
    );
  } catch {
    return file;
  }
}
