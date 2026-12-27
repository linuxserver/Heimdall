// Bundled modules don't set their own globals, but app.js and the Blade views
// expect these on window.
import Sortable from "sortablejs";
import Huebee from "huebee";
import { setAppImage, showIconOptions } from "./itemIcons";
import { encodeAddress, parseAddress, parseWebsite } from "./websiteLookup";

window.Sortable = Sortable;
window.Huebee = Huebee;
window.setAppImage = setAppImage;
window.showIconOptions = showIconOptions;
window.encodeAddress = encodeAddress;
window.parseAddress = parseAddress;
window.parseWebsite = parseWebsite;
