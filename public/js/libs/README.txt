Decoder libraries bundled so the viewers never load code from a CDN.
Files are unmodified copies of the published packages.

model-viewer 4.4.0 (public/js/model-viewer.latest.min.js) loads:
- draco/  Draco decoder 1.5.9 (draco_wasm_wrapper.js, draco_decoder.wasm)
          https://github.com/google/draco  Apache-2.0
          from Google's versioned decoder release 1.5.9
- basis/  Basis Universal transcoder 1.50 (basis_transcoder.js, basis_transcoder.wasm)
          https://github.com/BinomialLLC/basis_universal  Apache-2.0
          from three.js r183, examples/jsm/libs/basis/ (the transcoder model-viewer's KTX2Loader is built for)

Online 3D Viewer 0.18.0 (public/js/o3dv.min.js) loads:
- occt-import-js/  occt-import-js 0.0.23 (npm)  https://github.com/kovacsv/occt-import-js
                   LGPL-2.1 (see license.occt-import-js.txt, license.occt.txt)
- rhino3dm/         rhino3dm 8.35.0 (npm)  https://github.com/mcneel/rhino3dm  MIT
- web-ifc/          web-ifc 0.0.81 (npm)  https://github.com/ThatOpen/engine_web-ifc  MPL-2.0
- draco/            the same Draco decoder 1.5.9 as above (draco_wasm_wrapper.js is byte-identical to
                   draco3d 1.5.9's draco_decoder_nodejs.js, so one copy serves both viewers)

Changes to the two viewer bundles (also listed in each file's first line and in readme.txt):
- both: a one-line header (name, version, licence, source, changes); decoder locations point at
  these folders instead of CDN URLs. model-viewer resolves libs/ from import.meta.url; o3dv resolves
  libs/ from its own script URL (override with window.bp3dO3dvLibBase, an absolute URL ending in "/").
- model-viewer: the source-map comment is removed and the Lottie loader default is empty.
- o3dv: a zoom on/off switch (SetZoomStatus()) is added, and the unpkg defaults of Chevrotain's
  unused diagram generator are emptied.
