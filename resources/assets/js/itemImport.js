import createModal from "./modal";

const IMPORT_API_URL = "api/item";
const APP_LOAD_URL = "appload";

/**
 *
 * @param {object} item
 * @param {array} errors
 */
const updateStatus = ({ item, errors }) => {
  // eslint-disable-next-line no-console
  console.log(item, errors);
  const ok = errors.length === 0;

  // The title comes from the imported file, so it is added as text, never
  // as markup.
  const icon = document.createElement("i");
  icon.className = ok ? "fas fa-circle-check" : "fas fa-circle-xmark";

  const statusLine = document.createElement("li");
  statusLine.className = ok ? "success" : "fail";
  statusLine.append(
    icon,
    ok
      ? ` Imported: ${item.title} `
      : ` Failed: ${item.title} - ${errors
          .map(({ message }) => message)
          .join(" ")} `
  );
  document.querySelector(".import-status").append(statusLine);
};

/**
 *
 */
function clearStatus() {
  const statusContainer = document.querySelector(".import-status");
  statusContainer.innerHTML = "";
}

/**
 * What a failed validation says is wrong with the item, or "" for any other
 * answer.
 *
 * @param {Response} response
 * @returns {Promise<string>}
 */
const validationMessages = (response) =>
  response
    .json()
    .then(({ errors }) => Object.values(errors).flat().join(" "))
    .catch(() => "");

/**
 * Rejects when the server refuses the item, which fetch() does not do on its
 * own, with what validation said as the error's reason. Asking for JSON makes a
 * failed validation answer 422 instead of a redirect that fetch() would follow
 * to a 200.
 *
 * @param {object} data
 * @param {string} csrfToken
 */
const postToApi = (data, csrfToken) =>
  fetch(IMPORT_API_URL, {
    method: "POST",
    cache: "no-cache",
    redirect: "follow",
    headers: {
      Accept: "application/json",
      "Content-Type": "application/json",
      "X-CSRF-TOKEN": csrfToken,
    },
    body: JSON.stringify(data),
  }).then((response) => {
    if (response.ok) return response;

    return validationMessages(response).then((reason) => {
      throw Object.assign(new Error("Item refused"), { reason });
    });
  });

/**
 *
 * @returns {string}
 */
const getCSRFToken = () =>
  document.querySelector('meta[name="csrf-token"]').content;

/**
 *
 * @param {object} item
 * @param {object} appDetails
 * @returns {object}
 */
const mergeItemWithAppDetails = (item, appDetails) => ({
  pinned: item.pinned !== undefined ? item.pinned : 1,
  order: item.pinned_order !== undefined ? item.pinned_order : 0,
  tags: Array.isArray(item.tags) && item.tags.length ? item.tags : [0],

  appid: item.appid,
  title: item.title,
  colour: item.colour,
  url: item.url,
  appdescription: item.appdescription
    ? item.appdescription
    : appDetails.description,

  website: appDetails.website,

  // A zip import has already stored the item's own icon
  icon: item.icon ? item.icon : appDetails.iconview,
  config: item.description ? JSON.parse(item.description) : null,
});

/**
 *
 * @param {string|null} appId
 * @returns {Promise<{}>|Promise<any>}
 */
const fetchAppDetails = (appId) => {
  if (appId === null || appId === "null") {
    return Promise.resolve({});
  }

  return fetch(APP_LOAD_URL, {
    method: "POST",
    headers: {
      "Content-Type": "application/json",
      "X-CSRF-TOKEN": getCSRFToken(),
    },
    body: JSON.stringify({ app: appId }),
  }).then((response) => {
    // A missing app now returns a genuine 404 (see ItemController::appload).
    // fetch() does not reject on 4xx, so surface it as a rejection here to
    // keep importItems reporting "Failed to find app id" rather than treating
    // the {"error":...} body as a successful import.
    if (!response.ok) {
      return Promise.reject(new Error(`Failed to find app id: ${appId}`));
    }
    return response.json();
  });
};

/**
 *
 * @param {array} items
 */
const importItems = (items) => {
  items.forEach((item) => {
    const errors = [];

    fetchAppDetails(item.appid)
      .catch(() =>
        errors.push(new Error(`Failed to find app id: ${item.appid}`))
      )
      .then((appDetails) => {
        const itemWithAppDetails = mergeItemWithAppDetails(item, appDetails);
        const csrfToken = getCSRFToken();

        return postToApi(itemWithAppDetails, csrfToken);
      })
      .catch(({ reason }) => {
        // A missing app is reason enough for a failure that has none of its own
        if (reason || errors.length === 0) {
          errors.push(
            new Error(reason || `Failed to create item: ${item.title}`)
          );
        }
      })
      .finally(() => {
        updateStatus({
          item,
          errors,
        });
      });
  });
};

/**
 *
 * @param {Blob} file
 * @returns {Promise<unknown>}
 */
const readJSON = (file) =>
  new Promise((resolve, reject) => {
    const reader = new FileReader();

    reader.onload = (event) => {
      try {
        resolve(JSON.parse(event.target.result));
      } catch (e) {
        reject(new Error("Unable to read file"));
      }
    };
    reader.onerror = () => reject(new Error("Unable to read file"));

    reader.readAsText(file);
  });

/**
 * Zip backups start with the "PK\x03\x04" signature, whatever their name.
 *
 * @param {Blob} file
 * @returns {Promise<boolean>}
 */
const isZip = (file) =>
  file
    .slice(0, 4)
    .arrayBuffer()
    .then((buffer) => {
      const bytes = new Uint8Array(buffer);
      return (
        bytes[0] === 0x50 &&
        bytes[1] === 0x4b &&
        bytes[2] === 0x03 &&
        bytes[3] === 0x04
      );
    });

/**
 * Send a backup zip to the server: with preview it only reports what the zip
 * holds, otherwise it stores the icons and returns the items to create.
 *
 * @param {string} url
 * @param {Blob} file
 * @param {boolean} preview
 */
const postBackup = (url, file, preview) => {
  const body = new FormData();
  body.append("backup", file);
  body.append("_token", getCSRFToken());
  if (preview) body.append("preview", "1");

  return fetch(url, {
    method: "POST",
    body,
    headers: { Accept: "application/json" },
  }).then((response) =>
    response
      .json()
      .catch(() => ({}))
      .then((data) => {
        if (!response.ok) {
          throw new Error(data.message || "");
        }
        return data;
      })
  );
};

const fileInput = document.querySelector("input[name='import']");
const importButtons = document.querySelectorAll(".import-button");
const importModalElement = document.querySelector("#import-modal");

if (fileInput && importModalElement) {
  const modal = createModal(importModalElement);
  const { dataset } = importModalElement;
  const field = (name) =>
    importModalElement.querySelector(`[data-field="${name}"]`);
  const confirmButton = importModalElement.querySelector("[data-confirm]");

  // What the confirm button will import: a function returning the items
  let pending = null;

  // Counts the files inspected, so a slow result for an earlier file is
  // dropped instead of replacing what the modal shows for the current one
  let inspections = 0;

  const showError = (message) => {
    field("loading").hidden = true;
    field("counts").hidden = true;
    field("note").hidden = true;
    field("error").textContent = message;
    field("error").hidden = false;
    confirmButton.disabled = true;
  };

  const showCounts = (items, icons) => {
    field("loading").hidden = true;
    field("items").textContent = items;
    field("icons").textContent = icons;
    field("icons-row").hidden = icons === null;
    field("counts").hidden = false;
    confirmButton.disabled = items === 0;
    confirmButton.focus();
  };

  const inspect = (file) => {
    inspections += 1;
    const inspection = inspections;
    const isStale = () => inspection !== inspections;

    pending = null;
    field("name").textContent = file.name;
    field("kind").textContent = "";
    field("loading").hidden = false;
    field("counts").hidden = true;
    field("note").hidden = true;
    field("error").hidden = true;
    confirmButton.disabled = true;
    modal.open();

    isZip(file).then((zip) => {
      if (isStale()) return;

      if (zip) {
        field("kind").textContent = dataset.labelZip;
        postBackup(dataset.backupUrl, file, true)
          .then((data) => {
            if (isStale()) return;
            showCounts(data.items, data.icons);
            pending = () =>
              postBackup(dataset.backupUrl, file, false).then(
                (result) => result.items
              );
          })
          .catch((error) => {
            if (!isStale()) showError(error.message || dataset.errorZip);
          });
        return;
      }

      readJSON(file)
        .then((entries) => {
          if (isStale()) return;
          if (!Array.isArray(entries)) throw new Error("Not a list");
          // Skip entries that are not apps, as the server does for a zip
          const items = entries.filter(
            (entry) => entry !== null && typeof entry === "object"
          );
          if (entries.length && !items.length) throw new Error("No apps");
          field("kind").textContent = dataset.labelJson;
          showCounts(items.length, null);
          field("note").textContent = dataset.noIcons;
          field("note").hidden = false;
          // Icon paths only mean something next to the zip's icon files
          pending = () =>
            Promise.resolve(items.map(({ icon, ...item }) => item));
        })
        .catch(() => {
          if (isStale()) return;
          field("kind").textContent = dataset.labelUnknown;
          showError(
            /\.json$/i.test(file.name) ? dataset.errorJson : dataset.errorType
          );
        });
    });
  };

  confirmButton.addEventListener("click", () => {
    if (!pending) return;
    const run = pending;
    pending = null;
    modal.close();
    clearStatus();
    run()
      .then(importItems)
      .catch((error) => {
        const line = document.createElement("li");
        line.className = "fail";
        line.textContent = error.message || dataset.errorZip;
        document.querySelector(".import-status").appendChild(line);
      });
  });

  fileInput.addEventListener("change", () => {
    if (fileInput.files[0]) inspect(fileInput.files[0]);
  });

  importButtons.forEach((importButton) => {
    importButton.addEventListener("click", () => {
      const file = fileInput.files[0];
      if (file) inspect(file);
      else fileInput.click();
    });
  });
}
