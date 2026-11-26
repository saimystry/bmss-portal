"""Render one watermarked planner page. The PHP caller supplies trusted paths and identity."""
import json
import math
import sys

import pypdfium2 as pdfium
from PIL import Image, ImageDraw, ImageFont


def watermark(image, name, account, opened, font_path):
    font = ImageFont.truetype(font_path, max(12, min(30, image.width // 43)))
    small = ImageFont.truetype(font_path, max(11, font.size - 4))
    details = f"{account} | {opened}"
    caption = f"{name}\n{details}"
    tile = Image.new("RGBA", (max(1, image.width * 2 // 5), max(80, font.size * 4)))
    painter = ImageDraw.Draw(tile)
    while max(painter.textlength(line, font=font) for line in (name, details)) > tile.width - 8 and font.size > 9:
        font = ImageFont.truetype(font_path, font.size - 1)
    for index, line in enumerate((name, details)):
        painter.text((tile.width // 2, 6 + index * (font.size + 5)), line, font=font,
                     anchor="mt", fill=(16, 48, 95, 104), stroke_width=1,
                     stroke_fill=(255, 255, 255, 90))
    tile = tile.rotate(25, expand=True, resample=Image.Resampling.BICUBIC)
    output = image.convert("RGBA")
    for y in range(image.height // 10, image.height, max(95, image.height // 4)):
        for x in (image.width // 4, image.width * 3 // 4):
            output.alpha_composite(tile, (x - tile.width // 2, y - tile.height // 2))
    strip = Image.new("RGB", (image.width, small.size * 4), "#f1f4f9")
    ImageDraw.Draw(strip).multiline_text((8, 4), caption, font=small, fill="#142849", spacing=3)
    result = Image.new("RGB", (image.width, image.height + strip.height), "white")
    result.paste(output.convert("RGB"), (0, 0))
    result.paste(strip, (0, image.height))
    return result


def main():
    request = json.load(sys.stdin.buffer)
    with pdfium.PdfDocument(request["path"]) as document:
        count = len(document)
        number = request["page"]
        if not 1 <= count <= 300 or not 1 <= number <= count:
            return 3
        page = document[number - 1]
        width, height = page.get_size()
        if not all(math.isfinite(n) and n > 0 for n in (width, height)):
            return 3
        scale = min(3, 1800 / max(width, height))
        if min(width, height) * scale < 80:
            return 3
        bitmap = page.render(scale=scale, may_draw_forms=False)
        image = watermark(bitmap.to_pil(), request["name"], request["account"],
                          request["opened"], request["font"])
        sys.stdout.buffer.write(f"{count}\n".encode("ascii"))
        image.save(sys.stdout.buffer, format="JPEG", quality=88)
    return 0


if __name__ == "__main__":
    try:
        sys.exit(main())
    except (ValueError, OSError, RuntimeError, pdfium.PdfiumError):
        sys.exit(2)
