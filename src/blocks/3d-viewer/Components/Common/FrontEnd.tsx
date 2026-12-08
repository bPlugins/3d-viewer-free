
import { useRef, useState } from "react";
import { __ } from "@wordpress/i18n";
import Viewer from "./Viewer";
import createSetAttributes from "../../../../utils/createSetAttributes";

if (!Array.isArray(window.bp3dViewerMessages)) {
  window.bp3dViewerMessages = [];
}

const FrontEnd = ({ attributes }: { attributes: any }) => {
  const [attrs, setAttrs] = useState(attributes);

  const viewerRef = useRef(null);
  window.bp3dViewerMessages.push({ attributes, viewerRef });

  const setAttributes = createSetAttributes(setAttrs);
  const containerRef = useRef(null);

  if (attributes) {
    return <Viewer {...{ attributes: attrs, viewerRef, __, setAttributes, containerRef }} />;
  }
};

export default FrontEnd;

