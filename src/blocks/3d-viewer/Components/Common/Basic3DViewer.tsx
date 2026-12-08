import { useEffect, useRef, useState } from "react";

import posx from "../../../../../public/images/envmaps/fishermans_bastion/posx.jpg";
import posy from "../../../../../public/images/envmaps/fishermans_bastion/posy.jpg";
import posz from "../../../../../public/images/envmaps/fishermans_bastion/posz.jpg";
import negx from "../../../../../public/images/envmaps/fishermans_bastion/negx.jpg";
import negy from "../../../../../public/images/envmaps/fishermans_bastion/negy.jpg";
import negz from "../../../../../public/images/envmaps/fishermans_bastion/negz.jpg";
import hexToRGB from "../../../../utils/hexToRGB";
import matchProtocol from "../../../../utils/matchProtocol";
import { ADVANCED_ZOOM_EVENT } from "../../../../utils/zoomViewer";



interface Basic3DViewerProps {
  attributes: any;
  modelSrc: string;
}

const Basic3DViewer = (props: Basic3DViewerProps) => {
  const { attributes, modelSrc } = props;
  const { styles, O3DVSettings = {}, model, isBackend } = attributes;
  const { mouseControl, zoom = true } = O3DVSettings;
  const currentModel = model;

  const [, setViewerLoaded] = useState(false);
  const [hovered, setHovered] = useState(false);

  const parentDiv = useRef<HTMLDivElement>(null);
  const viewerRef = useRef<any>(null);
  const instanceRef = useRef<any>(null);

  // The Zoom toggle applies to a viewer already on screen (the editor preview), not only on the next load.
  useEffect(() => {
    instanceRef.current?.viewer?.navigation?.SetZoomStatus?.(zoom);
  }, [zoom]);

  // The zoom buttons move the camera directly, so they work with wheel zoom or mouse control off.
  useEffect(() => {
    const el = parentDiv.current;
    const onZoom = (event: Event) => {
      const navigation = instanceRef.current?.viewer?.navigation;
      if (!navigation) return;
      navigation.Zoom((event as CustomEvent).detail);
      navigation.Update();
    };
    el?.addEventListener(ADVANCED_ZOOM_EVENT, onZoom);
    return () => el?.removeEventListener(ADVANCED_ZOOM_EVENT, onZoom);
  }, []);

  useEffect(() => {
    const container = parentDiv.current;

    if (modelSrc && typeof window.OV !== 'undefined') {
      viewerRef.current?.Destroy();
      viewerRef.current?.canvas?.remove();
      viewerRef.current = null;


      if (viewerRef.current === null) {
        const rgb = hexToRGB(styles.bgColor) || { r: 255, g: 255, b: 255, a: 255 };
        instanceRef.current = new window.OV.EmbeddedViewer(parentDiv.current, {
          backgroundColor: new window.OV.RGBAColor(rgb.r, rgb.g, rgb.b, rgb.a),
          environmentSettings: new window.OV.EnvironmentSettings([posx, negx, posy, negy, posz, negz], false),
        });

        const models = [matchProtocol(modelSrc)];
        instanceRef.current.LoadModelFromUrlList(models);
        viewerRef.current = instanceRef.current;
        window.bp3dAdvancedViewer = instanceRef.current;
        setViewerLoaded(true);

        // handle zoom functionality
        instanceRef.current.viewer.navigation.SetZoomStatus(zoom);
      } else {
        viewerRef.current.LoadModelFromUrlList([matchProtocol(modelSrc)]);
        const Coord3D = new window.OV.Coord3D(0.0, 0.0, 0.0);
        viewerRef.current.viewer.SetCamera(new window.OV.Camera(new window.OV.Coord3D(0.0, 0.0, 1.0), Coord3D, new window.OV.Coord3D(0.0, 1.0, 0.0), 45.0));
        setTimeout(() => {
          window.dispatchEvent(new Event('resize'));
        }, 1000);

      }
    }

    return () => {
      const old = viewerRef.current;
      if (viewerRef.current !== null && parentDiv.current !== null) {
        delete viewerRef.current.model;
        viewerRef.current.viewer?.renderer?.resetState();
        // Cleared, not deleted: OV's window resize listener and a load still in flight call it later.
        viewerRef.current.viewer?.Clear();
        const gl = viewerRef.current.canvas?.getContext("webgl2");
        gl?.getExtension("WEBGL_lose_context")?.loseContext();
        const tempClone = viewerRef.current.canvas?.cloneNode(true);
        if (tempClone && viewerRef.current.canvas?.parentNode) {
          viewerRef.current.canvas.parentNode.replaceChild(tempClone, viewerRef.current.canvas);
        }
        if (parentDiv.current && parentDiv.current.children.length > 0) {
          parentDiv.current.removeChild(parentDiv.current.children[0]);
        }
        viewerRef.current.canvas?.parentNode?.removeChild(viewerRef.current.canvas);
        viewerRef.current.canvas?.remove();
        viewerRef.current = null;
        setViewerLoaded(false);
      }
      // OV leaves its status text ("Failed to import model…") here. A load still in flight removes its progress node from
      // parentElement when it finishes: move the leftovers to a detached holder, point the old instance at it, and drop its parameters.
      const sink = document.createElement("div");
      Array.from(container?.children || []).forEach((el) => {
        if (!Object.keys(el).some((key) => key.startsWith("__reactFiber$"))) sink.appendChild(el);
      });
      if (old) {
        old.parentElement = sink;
        old.parameters = {};
      }
    };
    // Not viewerLoaded: the effect sets it, so it re-ran and fetched the model a second time.
  }, [modelSrc, currentModel]);

  useEffect(() => {
    if (viewerRef.current?.viewer) {
      const rgb = hexToRGB(styles.bgColor);
      if (rgb && typeof window.OV !== 'undefined') {
        const ovColor = new window.OV.RGBAColor(rgb.r, rgb.g, rgb.b, rgb.a);
        viewerRef.current.viewer.SetBackgroundColor(ovColor);
      }
      setTimeout(() => {
        if (viewerRef.current?.viewer && parentDiv.current) {
          viewerRef.current.viewer.Resize(parentDiv.current.offsetWidth, parentDiv.current.offsetHeight);
          viewerRef.current.viewer.Render();
        }
      }, 10);
      window.bp3dViewer = viewerRef.current;
    }
  }, [styles, modelSrc]);

  // Resize when container size changes (e.g. tab becomes active/visible, or window is resized)
  useEffect(() => {
    if (!parentDiv.current) return;

    const observer = new ResizeObserver((entries) => {
      for (const entry of entries) {
        const { width, height } = entry.contentRect;
        if (viewerRef.current?.viewer && parentDiv.current) {
          const w = parentDiv.current.offsetWidth || width;
          const h = parentDiv.current.offsetHeight || height;
          if (w > 0 && h > 0) {
            viewerRef.current.viewer.Resize(w, h);
            viewerRef.current.viewer.Render();
          }
        }
      }
    });

    observer.observe(parentDiv.current);
    return () => {
      observer.disconnect();
    };
  }, []);


  return (
    <>
      <div
        ref={parentDiv}
        role={"img"}
        aria-label="Canvas showing the model in the 3D Viewer"
        onMouseEnter={() => setHovered(true)}
        onMouseLeave={() => setHovered(false)}
        className={`${(mouseControl && (!isBackend || hovered)) ? "" : "DMC"} ${viewerRef.current?.modelLoader?.inProgress} online_3d_viewer`}
      >

      </div>
    </>
  );
};

export default Basic3DViewer;
