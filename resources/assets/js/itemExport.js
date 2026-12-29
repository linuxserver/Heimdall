import createModal from "./modal";

const EXPORT_FILE_NAME = "HeimdallExport.json";
const EXPORT_API_URL = "api/item";

/**
 *
 * @param {string} fileName
 * @param {string} data
 */
function triggerFileDownload(fileName, data) {
  const a = document.createElement("a");

  const file = new Blob([data], {
    type: "application/json",
  });

  a.href = URL.createObjectURL(file);
  a.download = fileName;

  a.click();
}

/**
 * Data only: the item list as JSON, built in the browser from api/item. Any
 * other answer than that list shows one of the messages instead.
 *
 * @param {{error: string, errorSession: string}} messages
 */
const exportData = (messages) =>
  // Asking for JSON gets a 401 when a login is needed, not the login page
  fetch(EXPORT_API_URL, { headers: { Accept: "application/json" } })
    .then((response) => {
      if (response.ok) return response.json();

      throw Object.assign(new Error(`Export failed: ${response.status}`), {
        status: response.status,
      });
    })
    .then((data) => {
      if (!Array.isArray(data)) throw new Error("Not a list of items");

      triggerFileDownload(EXPORT_FILE_NAME, JSON.stringify(data, null, 2));
    })
    .catch((error) => {
      // eslint-disable-next-line no-console
      console.error(error);
      // eslint-disable-next-line no-alert
      window.alert(
        error.status === 401 ? messages.errorSession : messages.error
      );
    });

const exportButton = document.querySelector("#item-export");
const exportModalElement = document.querySelector("#export-modal");

if (exportButton && exportModalElement) {
  const modal = createModal(exportModalElement);

  exportButton.addEventListener("click", (event) => {
    event.preventDefault();
    modal.open();
  });

  exportModalElement.addEventListener("click", (event) => {
    const choice = event.target.closest("[data-export]");
    if (!choice) return;

    modal.close();
    if (choice.dataset.export === "zip") {
      // Data and icons: the server builds the zip and sends it as a download
      window.location.href = exportModalElement.dataset.backupUrl;
    } else {
      exportData(exportModalElement.dataset);
    }
  });
}
