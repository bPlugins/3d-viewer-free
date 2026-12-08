# ui/fields/standin — stand-in fields

The 3D Viewer admin design covers seven controls, and Codestar needs more than
that. Each file here fills one of those gaps. It is built only from the
design's tokens (`--bfields-*`) and its existing classes, so it sits on the
same screen without looking foreign.

They live apart from the transcribed components in `../` so each one can be
replaced on its own, without touching anything that was measured.

## What is here

| File | Codestar type | Why it is a stand-in |
| --- | --- | --- |
| `Link.tsx` | `link` | The design has no link picker. |
| `ImageTiles.tsx` | `image_select` | The MIME tile card with images; not in the design. |

`standin.css` holds the rules these two need, plus the composed row layouts
and states the design never drew: wide, fill and wrapping rows, the selector
chip's width, the meta box's title column, the `below` slot, titled display
rows, a multiple select, and the pressed dimensions link. The transcribed
sheet (`../../theme/admin.css`) has none of them.

## Replacing one

1. **Whole fields** (`Link`) are registered in `index.ts` →
   `registerStandInFields()`. Write the new component in `../`, register it
   in `../index.ts`, and remove the line and the file here.
2. **Presentations** (`ImageTiles`) are imported by the component beside them
   in `../` (`../Choice.tsx`). Replace the file in place, keeping its props,
   or move the new markup into that component and drop the import.
3. Remove the matching block from `standin.css`.
4. Run `npm run build`.

A replacement keeps the stored value shape documented in the component's
header.
