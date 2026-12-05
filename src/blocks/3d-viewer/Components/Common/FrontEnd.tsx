
import { useRef, useState } from "react";
import { __ } from "@wordpress/i18n";
import Viewer from "./Viewer";
import createSetAttributes from "../../../../utils/createSetAttributes";

if (!Array.isArray(window.modelViewerMessages)) {
  window.modelViewerMessages = [];
}

const FrontEnd = ({ attributes }: { attributes: any }) => {
  const [attrs, setAttrs] = useState(attributes);

  const viewerRef = useRef(null);
  window.modelViewerMessages.push({ attributes, viewerRef });

  const setAttributes = createSetAttributes(setAttrs);
  const containerRef = useRef(null);

  if (attributes) {
    return <Viewer {...{ attributes: attrs, viewerRef, __, setAttributes, containerRef }} />;
  }
};

export default FrontEnd;

