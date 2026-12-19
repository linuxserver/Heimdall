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
 * Data only: the item list as JSON, built in the browser from api/item.
 */
const exportData = () =>
  fetch(EXPORT_API_URL)
    .then((response) => {
      if (response.status !== 200) {
        // eslint-disable-next-line no-alert
        window.alert("An error occurred while exporting...");
      }

      return response.json();
    })
    .then((data) => {
      const exportedJson = JSON.stringify(data, null, 2);

      triggerFileDownload(EXPORT_FILE_NAME, exportedJson);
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
      exportData();
    }
  });
}
