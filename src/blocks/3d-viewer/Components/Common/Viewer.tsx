import { useEffect, useState } from "react";
import { __ as t } from "@wordpress/i18n";

import Style from "./Style";
import Basic3DViewer from "./Basic3DViewer";

import ShopLoopItemComponents from "./ShopLoopItemComponents";

import { Camera, Close, Download, ExitFullscreen, Fullscreen, Minus, Plus } from "./icons";
import downloadImageFromDataUrl from "../../../../utils/downloadImageFromDataUrl";
import download3DFile from "../../../../utils/download3DFile";
import openFullscreen from "../../../../utils/openFullscreen";
import closeFullscreen from "../../../../utils/closeFullscreen";
import { zoomAdvancedViewer, zoomModelViewer } from "../../../../utils/zoomViewer";

import ModelViewer from "./ModelViewer";
import ARQRCode from "./ARQRCode";
import ControlButton from "./ControlButton";

// interface
interface ViewerInterface {
  attributes: any;
  __: any;
  setAttributes: any;
  viewerRef: any;
  containerRef: any;
}

const Viewer = ({ attributes, __, setAttributes, viewerRef, containerRef }: ViewerInterface) => {
  const [isValid, setIsValid] = useState(false);
  const { uniqueId, model, fullscreen, cameraBtn, downloadBtn, zoomInOutBtn, align, woo, currentViewer = "modelViewer", O3DVSettings = {}, placement, arLink, position } = attributes;
  const { isFullscreen } = O3DVSettings;

  const modelSrc = model?.modelUrl;

  const currentModel = model;

  useEffect(() => {
    try {
      new URL(modelSrc);
      setIsValid(true);
    } catch (error) {
      setIsValid(false);
    }
  }, [uniqueId, model, modelSrc]);



  if (!modelSrc || !currentModel) {
    return <></>;
  }

  const zoomBy = (by: number) => {
    if (currentViewer === 'modelViewer') {
      zoomModelViewer(viewerRef.current, by);
    } else {
      zoomAdvancedViewer(containerRef.current, by);
    }
  }
  // model-viewer may still be downloading (it loads after the page); its toDataURL exists only once upgraded.
  const takeScreenshot = () => {
    const viewer = viewerRef.current;
    if (typeof viewer?.toDataURL === 'function') {
      downloadImageFromDataUrl(viewer.toDataURL(), 'model.png');
    }
  };
  const zoomIn = () => zoomBy(2);
  const zoomOut = () => zoomBy(-2);


  return (<>
    <div ref={containerRef} id={`${uniqueId}`} className={`modelViewerBlock b3dviewer ${position ? `position_${position}` : ""} ${woo ? "woocommerce" : ""}`}>
      <Style attributes={attributes} />


      <div className={`b3dviewer-wrapper bp_model_parent ${align ? `align${align}` : ""}`}>

        {modelSrc && isValid && (
          <>
            {currentViewer === "modelViewer" ? (
              <>
                <ModelViewer {...{ attributes, setAttributes, modelSrc, viewerRef, __ }} />

              </>
            ) : (
              <>
                <Basic3DViewer {...{ setAttributes, __, modelSrc, model: modelSrc, attributes }} />
              </>
            )}
          </>
        )}


        <div className="position-top-right">
          <ControlButton className="fullscreen-close" label={t("Exit fullscreen", "3d-viewer")} onClick={closeFullscreen}><Close /></ControlButton>
        </div>


        <div className="position-bottom-right">
          {zoomInOutBtn && placement !== 'shop-loop-item' && <>
            <ControlButton className="zoomInBtn" label={t("Zoom in", "3d-viewer")} onClick={zoomIn}><Plus /></ControlButton>
            <ControlButton className="zoomOutBtn" label={t("Zoom out", "3d-viewer")} onClick={zoomOut}><Minus /></ControlButton>
          </>}
          {['product-gallery-inline'].includes(placement) && <ShopLoopItemComponents container={containerRef} />}
          {((fullscreen && currentViewer === "modelViewer") || (currentViewer === "O3DViewer" && isFullscreen)) && (
            <>
              <ControlButton className="fullscreen-open" label={t("Enter fullscreen", "3d-viewer")} onClick={() => {
                openFullscreen(containerRef?.current?.querySelector(".bp_model_parent"));
              }}><Fullscreen size={20} /></ControlButton>
              {/* In fullscreen the button's own spot turns into Exit; Close stays top-right as well. */}
              <ControlButton className="fullscreen-exit" label={t("Exit fullscreen", "3d-viewer")} onClick={closeFullscreen}><ExitFullscreen size={20} /></ControlButton>
            </>
          )}
        </div>

        <div className="position-bottom-left">
          {currentViewer === 'modelViewer' && <>
            {cameraBtn && <ControlButton className="cameraBtn" label={t("Take screenshot", "3d-viewer")} onClick={takeScreenshot}><Camera /></ControlButton>}
            {currentModel?.arEnabled && (
              <ARQRCode {...{ viewerRef, arLink, placement, uniqueId }} />
            )}
          </>}
          {downloadBtn && modelSrc && <ControlButton className="downloadBtn" label={t("Download 3D model", "3d-viewer")} onClick={() => download3DFile(modelSrc)}><Download /></ControlButton>}
        </div>
      </div>


    </div>
  </>
  );
};

export default Viewer;
