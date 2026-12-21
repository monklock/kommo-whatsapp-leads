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

    const originalLabel = element.dataset.kwcOriginalLabel || element.textContent;
    element.dataset.kwcOriginalLabel = originalLabel;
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
    const fallbackClipboard = {
      async writeText(value) {
        if (clipboard && typeof clipboard.writeText === 'function') {
          try {
            await clipboard.writeText(value);
            return;
          } catch (error) {
            // The local site may be open in an insecure browser context.
          }
        }

        const activeElement = documentObject.activeElement;
        const field = documentObject.createElement('textarea');
        field.value = value;
        field.setAttribute('readonly', '');
        field.style.position = 'fixed';
        field.style.left = '-10000px';
        documentObject.body.appendChild(field);
        field.select();
        try {
          if (!documentObject.execCommand('copy')) {
            throw new Error('Clipboard unavailable');
          }
        } finally {
          field.remove();
          if (activeElement && typeof activeElement.focus === 'function') {
            activeElement.focus({ preventScroll: true });
          }
        }
      }
    };

    documentObject.addEventListener('click', async (event) => {
      const target = event.target && typeof event.target.closest === 'function'
        ? event.target.closest('.kwc-copy-value')
        : null;

      if (!target) {
        return;
      }

      try {
        if (await copyValue(target, fallbackClipboard, schedule)) {
          const announcement = documentObject.getElementById('kwc-copy-announcement');
          if (announcement) {
            announcement.textContent = target.dataset.kwcCopiedLabel || 'Copied';
          }
        }
      } catch (error) {
        // Keep the original label when the browser rejects clipboard access.
      }
    });
  }

  /**
   * Draw a sparkline from actual daily report values.
   * @param {HTMLCanvasElement} canvas Chart element.
   * @returns {void}
   */
  function drawChart(canvas) {
    const values = JSON.parse(canvas.dataset.kwcSeries);
    if (!Array.isArray(values) || !values.length) {
      return;
    }

    const width = canvas.clientWidth;
    const height = canvas.clientHeight;
    if (!width || !height) {
      return;
    }

    const scale = root.devicePixelRatio || 1;
    canvas.width = width * scale;
    canvas.height = height * scale;
    const context = canvas.getContext('2d');
    if (!context) {
      return;
    }

    context.scale(scale, scale);
    const max = Math.max(1, ...values);
    const color = root.getComputedStyle(canvas).color;
    const top = 2;
    const bottom = height - 2;
    const yFor = (value) => bottom - Math.max(0, value) / max * (bottom - top);
    context.strokeStyle = color;
    context.fillStyle = color;
    context.lineWidth = 2;
    context.lineJoin = 'round';
    context.lineCap = 'round';

    if (canvas.dataset.kwcChart === 'bars') {
      const step = width / values.length;
      context.globalAlpha = 0.6;
      values.forEach((value, index) => {
        const y = yFor(value);
        const x = index * step + step * 0.2;
        const barWidth = step * 0.6;
        const barHeight = bottom - y;
        if (typeof context.roundRect === 'function' && barHeight > 0) {
          context.beginPath();
          context.roundRect(x, y, barWidth, barHeight, [Math.min(2, barWidth / 2, barHeight / 2), Math.min(2, barWidth / 2, barHeight / 2), 0, 0]);
          context.fill();
        } else {
          context.fillRect(x, y, barWidth, barHeight);
        }
      });
      return;
    }

    context.beginPath();
    const points = values.map((value, index) => ({
      x: values.length === 1 ? 1 : 1 + index * (width - 2) / (values.length - 1),
      y: yFor(value)
    }));
    context.moveTo(points[0].x, points[0].y);
    for (let index = 1; index < points.length; index += 1) {
      const previous = points[index - 1];
      const current = points[index];
      const middle = (previous.x + current.x) / 2;
      context.bezierCurveTo(middle, previous.y, middle, current.y, current.x, current.y);
    }
    if (points.length === 1) {
      context.lineTo(width - 1, points[0].y);
    }
    context.stroke();
    context.lineTo(width - 1, bottom);
    context.lineTo(1, bottom);
    context.closePath();
    const fill = context.createLinearGradient(0, top, 0, bottom);
    fill.addColorStop(0, color);
    fill.addColorStop(1, color.startsWith('rgb(') ? color.replace(/^rgb\((.*)\)$/, 'rgba($1, 0)') : 'transparent');
    context.fillStyle = fill;
    context.globalAlpha = 0.17;
    context.fill();
  }

  /**
   * Redraw charts if the viewport or WordPress navigation changes their width.
   * @param {Document} documentObject Admin document.
   * @returns {void}
   */
  function initializeCharts(documentObject) {
    const charts = documentObject.querySelectorAll('.kwc-sparkline');
    if (typeof root.ResizeObserver === 'function') {
      const observer = new root.ResizeObserver((entries) => {
        entries.forEach((entry) => drawChart(entry.target));
      });
      charts.forEach((chart) => observer.observe(chart));
      return;
    }
    const redraw = () => charts.forEach(drawChart);
    redraw();
    root.addEventListener('resize', redraw);
  }

  /**
   * Confirm single-row or selected-page removal before submitting an admin POST.
   * @param {Document} documentObject Admin document.
   */
  function initializeDeletion(documentObject) {
    const form = documentObject.getElementById('kwc-delete-form');
    if (!form) {
      return;
    }

    const selectAll = documentObject.getElementById('kwc-select-all');
    const bulkButton = documentObject.getElementById('kwc-delete-selected');
    const countLabel = documentObject.getElementById('kwc-selected-count');
    const checkboxes = [...documentObject.querySelectorAll('input[name="delete_ids[]"][form="kwc-delete-form"]')];
    const selectedCount = () => checkboxes.filter(checkbox => checkbox.checked).length;

    function updateSelection() {
      const count = selectedCount();
      bulkButton.disabled = count === 0;
      countLabel.textContent = '(' + count + ')';
      selectAll.checked = count > 0 && count === checkboxes.length;
      selectAll.indeterminate = count > 0 && count < checkboxes.length;
    }

    selectAll.addEventListener('change', () => {
      checkboxes.forEach(checkbox => { checkbox.checked = selectAll.checked; });
      updateSelection();
    });
    checkboxes.forEach(checkbox => checkbox.addEventListener('change', updateSelection));
    form.addEventListener('submit', event => {
      const submitter = event.submitter;
      const confirmation = form.elements.namedItem('delete_confirmed');
      confirmation.value = '0';
      let message = '';
      if (submitter && submitter.name === 'delete_id') {
        message = form.dataset.confirmSingle.replace('%s', submitter.value);
      } else if (submitter && submitter.name === 'delete_selected' && selectedCount() > 0) {
        message = form.dataset.confirmBulk.replace('%d', String(selectedCount()));
      }

      if (!message || !root.confirm(message)) {
        event.preventDefault();
        return;
      }
      confirmation.value = '1';
    });
    updateSelection();
  }

  /**
   * Keep one metric explanation open and dismiss it when leaving the control.
   * @param {Document} documentObject Admin document.
   */
  function initializeMetricHelp(documentObject) {
    const explanations = [...documentObject.querySelectorAll('.kwc-metric-help')];
    explanations.forEach(explanation => {
      explanation.addEventListener('toggle', () => {
        if (explanation.open) {
          explanations.forEach(other => {
            if (other !== explanation) {
              other.open = false;
            }
          });
        }
      });
    });
    documentObject.addEventListener('click', event => {
      explanations.forEach(explanation => {
        if (explanation.open && !explanation.contains(event.target)) {
          explanation.open = false;
        }
      });
    });
    documentObject.addEventListener('keydown', event => {
      if (event.key === 'Escape') {
        const open = explanations.find(explanation => explanation.open);
        if (open) {
          open.open = false;
          open.querySelector('summary').focus();
        }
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
    initializeCharts(root.document);
    initializeDeletion(root.document);
    initializeMetricHelp(root.document);
  }
})(typeof globalThis !== 'undefined' ? globalThis : this);
