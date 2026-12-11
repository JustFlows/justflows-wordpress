/**
 * Tools → Export to Justflows: runs the export one step at a time and shows
 * its progress, then offers the download.
 */
(function () {
  "use strict";
  var config = window.justflowsExport;
  var start = document.getElementById("justflows-export-start");
  if (!config || !start) return;
  var status = document.getElementById("justflows-export-status");
  var progress = document.getElementById("justflows-export-progress");
  var ready = document.getElementById("justflows-export-ready");
  var uploads = document.getElementById("justflows-export-uploads");

  /** One step on the server; `first` starts a new export. */
  function step(first) {
    var body = new FormData();
    body.append("action", "justflows_export_step");
    body.append("nonce", config.nonce);
    if (first) {
      body.append("start", "1");
      if (uploads && uploads.checked) body.append("uploads", "1");
    }
    return fetch(config.ajaxUrl, { method: "POST", body: body, credentials: "same-origin" })
      .then(function (res) {
        return res.json().catch(function () {
          throw new Error("HTTP " + res.status);
        });
      })
      .then(function (json) {
        if (!json || !json.success) throw new Error((json && json.data && json.data.message) || "Unknown error");
        return json.data;
      });
  }

  function show(state) {
    var text = config.steps[state.step] || "";
    if (state.step === "uploads") text = text.replace("%1$s", state.done).replace("%2$s", state.total);
    status.textContent = text;
    progress.hidden = false;
    progress.value = state.total ? Math.round((state.done / state.total) * 100) : 0;
  }

  function loop(state) {
    if (state.status === "failed") throw new Error(state.error);
    if (state.status === "done") {
      progress.value = 100;
      status.textContent = "";
      ready.hidden = false;
      return;
    }
    show(state);
    return step(false).then(loop);
  }

  start.addEventListener("click", function () {
    start.disabled = true;
    if (uploads) uploads.disabled = true;
    status.textContent = config.steps.content;
    step(true)
      .then(loop)
      .catch(function (error) {
        status.textContent = config.failed + " " + error.message;
        start.disabled = false;
        if (uploads) uploads.disabled = false;
      });
  });
})();
