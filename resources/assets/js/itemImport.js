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
    ok ? ` Imported: ${item.title} ` : ` Failed: ${item.title} - ${errors[0]} `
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
      "Content-Type": "application/json",
      "X-CSRF-TOKEN": csrfToken,
    },
    body: JSON.stringify(data),
  });

/**
 *
 * @returns {string}
 */
const getCSRFToken = () => {
  const tokenSelector = 'input[name="_token"]';
  return document.querySelector(tokenSelector).value;
};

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

  icon: appDetails.iconview,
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
      .catch(() =>
        errors.push(new Error(`Failed to create item: ${item.title}`))
      )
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
    try {
      const reader = new FileReader();

      reader.onload = (event) => {
        const contents = event.target.result;
        resolve(JSON.parse(contents));
      };

      reader.readAsText(file);
    } catch (e) {
      reject(new Error("Unable to read file"));
    }
  });

/**
 *
 * @param {Blob} file
 */
const openFileForImport = (file) => {
  clearStatus();

  return readJSON(file)
    .catch((error) => {
      // eslint-disable-next-line no-console
      console.error(error);
    })
    .then(importItems);
};

const fileInput = document.querySelector("input[name='import']");
const importButtons = document.querySelectorAll(".import-button");

if (fileInput && importButtons) {
  importButtons.forEach((importButton) => {
    importButton.addEventListener("click", () => {
      const file = fileInput.files[0];
      if (!file) {
        return;
      }
      openFileForImport(file);
    });
  });
  fileInput.addEventListener("change", openFileForImport, false);
}
