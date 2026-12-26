"""Regenerate optional storefront glyph subsets with fonttools[woff] 4.69.1.

Run after upgrading Font Awesome. npm builds use the checked-in WOFF2 files.
The original fonts stay available as fallback for arbitrary extension icons.
"""
import json
import re
from pathlib import Path

from fontTools import subset
from fontTools.ttLib import TTFont

root = Path(__file__).resolve().parents[1]
vendor = root / 'node_modules/@fortawesome/fontawesome-free'
view = root / 'ocn_theme_ai_simple.ocmod/catalog/view'
icons = json.loads((vendor / 'metadata/icon-families.json').read_text('utf-8'))
names = {'sun', 'moon', 'circle-half-stroke', 'star-half-stroke', 'heart', 'star',
         'circle-check', 'circle-info', 'circle-exclamation', 'triangle-exclamation'}
for folder in [view / 'template', root / 'src', view.parent / 'controller']:
    for file in folder.rglob('*'):
        if file.suffix in ('.twig', '.js', '.php'):
            names.update(re.findall(r'\bfa-([a-z0-9-]+)', file.read_text('utf-8')))
points = {int(icon['unicode'], 16) for name, icon in icons.items()
          if names.intersection([name, *icon.get('aliases', {}).get('names', [])])}

for style, weight in [('solid', 900), ('regular', 400)]:
    font = TTFont(vendor / f'webfonts/fa-{style}-{weight}.woff2', recalcTimestamp=False)
    selector = subset.Subsetter()
    selector.populate(unicodes=points)
    selector.subset(font)
    family = 'OCN Store Icons'
    for record in font['name'].names:
        label = {1: family, 2: style.title(), 3: family + ' ' + style, 4: family + ' ' + style,
                 6: 'OCNStoreIcons-' + style, 16: family, 17: style.title()}.get(record.nameID)
        if label:
            record.string = label.encode(record.getEncoding())
    font.flavor = 'woff2'
    font.save(view / f'webfonts/ocn-{style}.woff2')
    print(style, len(font.getBestCmap()))
