#!/usr/bin/env python3
"""scenes.js → one animated WebP per sentence (loop, no sound). Usage: render.py OUT_DIR [--size 480] [--only name]
Chrome draws all the frames of a clip in one page (a grid) and this script cuts them."""
import argparse, json, re, shutil, subprocess, tempfile
from pathlib import Path
from PIL import Image

HERE = Path(__file__).parent
FRAMES, COLS, FPS = 72, 9, 24

def main():
    a = argparse.ArgumentParser(); a.add_argument('out'); a.add_argument('--size', type=int, default=480); a.add_argument('--only')
    o = a.parse_args(); out = Path(o.out); out.mkdir(parents=True, exist_ok=True)
    js = (HERE / 'scenes.js').read_text(); names = re.findall(r"^  '([a-z-]+)': t =>", js, re.M)
    chrome = next(filter(None, map(shutil.which, ('google-chrome', 'chromium', 'google-chrome-stable'))))
    s, rows = o.size, FRAMES // COLS
    for n in names:
        if o.only and o.only != n: continue
        with tempfile.TemporaryDirectory() as d:
            page, shot = Path(d) / 'p.html', Path(d) / 's.png'
            page.write_text(f'<!DOCTYPE html><meta charset="utf-8"><style>body{{margin:0;width:{s*COLS}px;font-size:0}}svg{{width:{s}px;height:{s}px}}</style><body><script>{js}\n'
                f'document.body.innerHTML=Array.from({{length:{FRAMES}}},(_,i)=>`<svg viewBox="0 0 400 400">${{scenes[{json.dumps(n)}](i/{FRAMES})}}</svg>`).join("")</script>')
            subprocess.run([chrome, '--headless=new', '--disable-gpu', '--hide-scrollbars', f'--window-size={s*COLS},{s*rows}', f'--screenshot={shot}', page.as_uri()], check=True, capture_output=True)
            im = Image.open(shot).convert('RGB')
            fr = [im.crop((i % COLS * s, i // COLS * s, i % COLS * s + s, i // COLS * s + s)) for i in range(FRAMES)]
        fr[0].save(out / f'{n}.webp', save_all=True, append_images=fr[1:], duration=[42, 42, 41] * (FRAMES // 3), loop=0, quality=66, method=4)
        print(n, (out / f'{n}.webp').stat().st_size // 1024, 'KB')

main()
