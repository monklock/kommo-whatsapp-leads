(function (root) {
  'use strict';

  /**
   * Copy a report value and briefly show success feedback.
   *
   * @param {HTMLElement} element Copy control.
   * @param {Clipboard|null} clipboard Clipboard implementation.
   * @param {Function} schedule Timeout scheduler.
   * @returns {Promise<boolean>} Whether the value was copied.
   */
  async function copyValue(element, clipboard, schedule) {
    const value = element && element.dataset ? element.dataset.kwcCopy : '';

    if (!value || !clipboard || typeof clipboard.writeText !== 'function') {
      return false;
    }

    await clipboard.writeText(value);

    const originalLabel = element.textContent;
    element.textContent = element.dataset.kwcCopiedLabel || 'Copied';
    schedule(() => {
      element.textContent = originalLabel;
    }, 1200);

    return true;
  }

  /**
   * Attach copy behavior to the report document.
   *
   * @param {Document} documentObject Admin document.
   * @param {Clipboard|null} clipboard Clipboard implementation.
   * @param {Function} schedule Timeout scheduler.
   * @returns {void}
   */
  function initialize(documentObject, clipboard, schedule) {
    documentObject.addEventListener('click', async (event) => {
      const target = event.target && typeof event.target.closest === 'function'
        ? event.target.closest('.kwc-copy-value')
        : null;

      if (!target) {
        return;
      }

      try {
        await copyValue(target, clipboard, schedule);
      } catch (error) {
        // Keep the original label when the browser rejects clipboard access.
      }
    });
  }

  const api = { copyValue, initialize };

  if (typeof module !== 'undefined' && module.exports) {
    module.exports = api;
  }

  if (root.document) {
    initialize(
      root.document,
      root.navigator && root.navigator.clipboard ? root.navigator.clipboard : null,
      root.setTimeout.bind(root)
    );
  }
})(typeof globalThis !== 'undefined' ? globalThis : this);
