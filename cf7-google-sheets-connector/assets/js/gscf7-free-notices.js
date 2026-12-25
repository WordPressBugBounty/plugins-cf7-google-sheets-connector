document.addEventListener("DOMContentLoaded", function () {
  if (typeof gscf7FreeGlobal === "undefined") {
    return;
  }

  document
    .querySelectorAll(".gscf7-free-gn-activate-banner, .gscf7-free-gn-upgrade-banner")
    .forEach(function (box) {
      box.querySelectorAll("[data-do]").forEach(function (btn) {
        btn.addEventListener("click", function () {
          var data = new FormData();
          data.append("action", "gscf7_free_global_notice_action");
          data.append("nonce", gscf7FreeGlobal.nonce);
          data.append("do", btn.getAttribute("data-do"));
          data.append("notice", btn.getAttribute("data-notice") || "review");

          fetch(gscf7FreeGlobal.ajax_url, {
            method: "POST",
            body: data,
            credentials: "same-origin",
          });

          box.style.display = "none";
        });
      });
    });
});
