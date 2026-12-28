const REFRESH_INTERVAL_SMALL = 5000;
const REFRESH_INTERVAL_BIG = 30000;
const RETRY_INTERVAL_MAX = 300000;
const QUEUE_PROCESSING_INTERVAL = 1000;
const CONTAINER_SELECTOR = ".livestats-container";

/**
 * @returns {*[]}
 */
function createQueue() {
  const queue = [];
  let suspended = false;

  function processQueue() {
    if (queue.length === 0 || suspended === true) {
      return;
    }

    const next = queue.shift();
    next();
  }

  document.addEventListener("visibilitychange", () => {
    suspended = document.hidden;
  });

  setInterval(processQueue, QUEUE_PROCESSING_INTERVAL);

  return queue;
}

/**
 * @returns {NodeListOf<Element>}
 */
function getContainers() {
  return document.querySelectorAll(CONTAINER_SELECTOR);
}

/**
 *
 * @param {boolean} dataOnly
 * @param {boolean} active
 * @returns {number}
 */
function getQueueInterval(dataOnly, active) {
  if (dataOnly) {
    return REFRESH_INTERVAL_BIG;
  }

  if (active) {
    return REFRESH_INTERVAL_SMALL;
  }

  return REFRESH_INTERVAL_BIG;
}

/**
 * Half a minute after the first failure, and twice as long after each next one
 *
 * @param {number} failures how many requests in a row have failed
 * @returns {number}
 */
function getRetryInterval(failures) {
  return Math.min(
    REFRESH_INTERVAL_BIG * 2 ** (failures - 1),
    RETRY_INTERVAL_MAX
  );
}

/**
 * @param {HTMLElement} container
 * @param {array} queue
 * @returns {function(): Promise<void>}
 */
function createUpdateJob(container, queue) {
  const id = container.getAttribute("data-id");
  // Data only attribute seems to indicate that the item should not be updated that often
  const isDataOnly = container.getAttribute("data-dataonly") === "1";
  let failures = 0;

  const update = () =>
    // Asking for JSON gets a 401 when a login is needed. A redirect would make
    // this address the page to return to after logging in.
    fetch(`get_stats/${id}`, { headers: { Accept: "application/json" } })
      .then((response) => {
        if (response.ok) {
          return response.json();
        }

        throw Object.assign(
          new Error(`Network response was not ok: ${response.status}`),
          { status: response.status }
        );
      })
      .then((data) => {
        // eslint-disable-next-line no-param-reassign
        container.innerHTML = data.html;
        failures = 0;

        return getQueueInterval(isDataOnly, data.status === "active");
      })
      .catch((error) => {
        // eslint-disable-next-line no-console
        console.error(error);
        failures += 1;

        // Trying again does not help once the session has ended
        return error.status === 401 ? null : getRetryInterval(failures);
      })
      .then((interval) => {
        if (interval !== null) {
          setTimeout(() => queue.push(update), interval);
        }
      });

  return update;
}

const livestatContainers = getContainers();

if (livestatContainers.length > 0) {
  const myQueue = createQueue();

  livestatContainers.forEach((container) => {
    createUpdateJob(container, myQueue)();
  });
}
