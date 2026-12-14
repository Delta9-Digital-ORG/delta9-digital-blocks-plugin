# 3D model credits

Both single-product models are original to this project. No third-party
assets, no attribution requirement.

- `yb_can.glb`: standard 12 oz (211/413) can, 66 × 122.2 mm, lathed in
  Blender from measurements. Materials: `Label` (the printed wrap, UV 0–1
  round the body, seam at the back) and `Aluminum`.
- `yb_pouch.glb`: Green Rush Packaging GRPGNP46.1 quarter-oz Grip 'N Pull
  bag, 4.00 × 6.625" with a 2" bottom gusset, built in Blender from the
  printer's die-line. Materials: `Front` and `Back` (the printed faces, from
  the tear line to the bottom seam between the side seals, UV 0–1), and
  `Body` (tear strip, seals, gusset).

The label art is the printer's flat artwork per product (`_yb_label_image`,
plus `_yb_label_back_image` for the pouch back), cropped to those faces.
label.js draws a fallback wrap for a can with no art.
