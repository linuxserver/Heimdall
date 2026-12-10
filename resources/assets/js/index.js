// Plain scripts that rely on globals, imported for their side effects in the
// order they need to run. jQuery is loaded separately from public/js.
import "./globals";
import "./jquery-ui.min";
import "./app";
import "./searchProviderPicker";
import "./settingsSearchProvider";
import "./keyBindings";
import "./quicklauncher";
import "./itemExport";
import "./itemImport";
import "./liveStatRefresh";
