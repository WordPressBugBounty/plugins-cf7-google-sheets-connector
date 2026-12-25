/* Settings > Webhooks (list and editor), free version. */
jQuery(function ($) {
  "use strict";

  function showMessage($box, text, ok) {
    $box.find(".gscf7-wh-message")
      .first()
      .text(text || "")
      .toggleClass("is-error", !ok)
      .toggleClass("is-success", !!ok);
  }

  function request($box, action, data, $button) {
    if ($button) {
      $button.prop("disabled", true).addClass("is-busy").attr("aria-busy", "true");
    }
    showMessage($box, "", true);

    return $.post(
      gscf7FreeWebhook.ajaxUrl,
      $.extend({ action: "gscf7_free_webhook_" + action, security: gscf7FreeWebhook.nonce }, data)
    )
      .then(function (response) {
        if (response && response.success) {
          return response.data || {};
        }
        var message = response && response.data && response.data.message;
        return $.Deferred().reject(message);
      }, function (xhr) {
        // Permission errors arrive with status 403; "-1" means the nonce is too old.
        var error = xhr.responseJSON && xhr.responseJSON.data && xhr.responseJSON.data.message;
        if (!error && xhr.responseText === "-1") {
          error = gscf7FreeWebhook.expired;
        }
        return $.Deferred().reject(error);
      })
      .fail(function (message) {
        showMessage($box, message || gscf7FreeWebhook.genericError, false);
      })
      .always(function () {
        if ($button) {
          $button.prop("disabled", false).removeClass("is-busy").removeAttr("aria-busy");
        }
      });
  }

  /* ---------- Popups ---------- */

  function closePopup() {
    $(".gscf7-wh-popup").prop("hidden", true);
  }

  $(document).on("click", ".gscf7-wh-popup-cancel", closePopup);

  $(document).on("click", ".gscf7-wh-popup", function (event) {
    if (event.target === this) {
      closePopup();
    }
  });

  $(document).on("keydown", function (event) {
    if (event.key === "Escape") {
      closePopup();
    }
  });

  /* ---------- List ---------- */

  $(document).on("click", ".gscf7-wh-show-add", function () {
    var $button = $(this);
    var $add = $(".gscf7-wh-add");
    var open = $add.prop("hidden");

    // The free version has one webhook: offer Pro instead of the form.
    if (open && String($button.data("limit-reached")) === "1") {
      $(".gscf7-wh-limit-popup").prop("hidden", false).find(".gscf7-wh-popup-cancel").trigger("focus");
      return;
    }

    $add.prop("hidden", !open);
    $button.attr("aria-expanded", open).text($button.data(open ? "close-label" : "open-label"));
  });

  $(document).on("input change", ".gscf7-wh-new-name, .gscf7-wh-new-form", function () {
    if ($.trim(this.value) !== "") {
      $(this).siblings(".gscf7-wh-required").prop("hidden", true);
    }
  });

  $(document).on("click", ".gscf7-wh-create", function () {
    var $box = $(this).closest(".gscf7-wh");
    var missing = false;

    $box.find(".gscf7-wh-new-name, .gscf7-wh-new-form").each(function () {
      var empty = $.trim(this.value) === "";
      $(this).siblings(".gscf7-wh-required").prop("hidden", !empty);
      missing = missing || empty;
    });
    if (missing) {
      return;
    }

    request($box, "create", {
      webhook_name: $box.find(".gscf7-wh-new-name").val(),
      form_id: $box.find(".gscf7-wh-new-form").val()
    }, $(this)).done(function (data) {
      // Keep the loader while the editor opens.
      $box.find(".gscf7-wh-create").prop("disabled", true).addClass("is-busy");
      window.location.href = data.edit_url;
    });
  });

  $(document).on("change", ".gscf7-wh-toggle", function () {
    var $toggle = $(this);

    request($toggle.closest(".gscf7-wh"), "toggle", {
      webhook_id: $toggle.closest("tr").data("webhook-id"),
      is_enabled: $toggle.prop("checked") ? 1 : 0
    }, $toggle).fail(function () {
      $toggle.prop("checked", !$toggle.prop("checked"));
    });
  });

  $(document).on("click", ".gscf7-wh-delete", function () {
    var $popup = $(this).closest(".gscf7-wh").find(".gscf7-wh-delete-popup");

    $popup.data("webhook-id", $(this).closest("tr").data("webhook-id")).prop("hidden", false);
    $popup.find(".gscf7-wh-popup-cancel").trigger("focus");
  });

  $(document).on("click", ".gscf7-wh-popup-confirm", function () {
    var $box = $(this).closest(".gscf7-wh");
    var webhookId = $box.find(".gscf7-wh-delete-popup").data("webhook-id");
    var $row = $box.find('tr[data-webhook-id="' + webhookId + '"]');

    closePopup();

    request($box, "delete", { webhook_id: webhookId }, $row.find(".gscf7-wh-delete"))
      .done(function () {
        showMessage($box, gscf7FreeWebhook.deleted, true);
        // Time to read the message before reloading.
        setTimeout(function () {
          window.location.reload();
        }, 1500);
      });
  });

  // Full URL on hover. Added to <body> so the scrolling table cannot clip it.
  var $tip = null;

  function hideTip() {
    if ($tip) {
      $tip.remove();
      $tip = null;
    }
  }

  $(document)
    .on("mouseenter", ".gscf7-wh-list-url[data-full-url]", function () {
      var box = this.getBoundingClientRect();

      hideTip();
      $tip = $('<div class="gscf7-wh-tooltip" role="tooltip"></div>')
        .text($(this).attr("data-full-url"))
        .appendTo("body");
      $tip.css({ left: box.left, top: Math.max(0, box.top - $tip.outerHeight() - 6) });
    })
    .on("mouseleave", ".gscf7-wh-list-url[data-full-url]", hideTip);

  /* ---------- Editor ---------- */

  // Enable needs a name and URL; Send Test Data needs Enable.
  function syncState($form) {
    var ready = $.trim($form.find(".gscf7-wh-name").val()) !== "" &&
      $.trim($form.find(".gscf7-wh-url").val()) !== "";
    var $enabled = $form.find(".gscf7-wh-enabled");
    var $label = $enabled.closest(".gscf7-wh-enable");

    if (!ready) {
      $enabled.prop("checked", false);
    }
    $enabled.prop("disabled", !ready);
    $label.toggleClass("is-locked", !ready).attr("title", ready ? "" : $label.data("locked-title") || "");
    $form.find(".gscf7-wh-test").prop("disabled", !$enabled.prop("checked"));
  }

  $(document).on("input change", ".gscf7-wh-name, .gscf7-wh-url, .gscf7-wh-enabled", function () {
    if ($.trim($(this).val()) !== "") {
      $(this).siblings(".gscf7-wh-required").prop("hidden", true);
    }
    syncState($(this).closest("form"));
  });

  $(".gscf7-wh-editor").each(function () {
    syncState($(this));
  });

  // Choosing which fields are sent is a Pro feature.
  $(document).on("click", ".gscf7-wh-add-row", function () {
    $(".gscf7-wh-limit-popup").prop("hidden", false).find(".gscf7-wh-popup-cancel").trigger("focus");
  });

  // Another form: show that form's fields.
  $(document).on("change", ".gscf7-wh-form", function () {
    var $form = $(this).closest("form");

    request($form, "form_fields", { form_id: this.value }).done(function (data) {
      var template = $form.find(".gscf7-wh-row-template")[0];
      var $rows = $form.find(".gscf7-wh-rows").empty();

      $.each(data.rows, function (index, row) {
        var $row = $(document.importNode(template.content, true)).children("tr");

        $row.find("input").eq(0).val(row.label);
        $row.find("input").eq(1).val(row.key);
        $rows.append($row);
      });
    });
  });

  function editorData($form) {
    return {
      webhook_id: $form.data("webhook-id"),
      webhook_name: $form.find(".gscf7-wh-name").val(),
      webhook_url: $form.find(".gscf7-wh-url").val(),
      form_id: $form.find(".gscf7-wh-form").val(),
      is_enabled: $form.find(".gscf7-wh-enabled").prop("checked") ? 1 : 0,
      payload_format: $form.find('[name="payload_format"]:checked').val()
    };
  }

  function submit($form, action, $button) {
    var empty = false;

    // Name and URL are needed to save or test: show where, instead of a request that fails.
    $form.find(".gscf7-wh-name, .gscf7-wh-url").each(function () {
      var isEmpty = $.trim(this.value) === "";
      $(this).siblings(".gscf7-wh-required").prop("hidden", !isEmpty);
      empty = empty || isEmpty;
    });
    if (empty) {
      showMessage($form, "", true);
      return;
    }

    // One action at a time.
    var $actions = $form.find('.gscf7-wh-test, [type="submit"]').prop("disabled", true);

    request($form, action, editorData($form), $button)
      .done(function (data) {
        showMessage($form, data.message, true);
      })
      .always(function () {
        $actions.prop("disabled", false);
        syncState($form);
      });
  }

  $(document).on("submit", ".gscf7-wh-editor", function (event) {
    event.preventDefault();
    submit($(this), "save", $(this).find('[type="submit"]'));
  });

  $(document).on("click", ".gscf7-wh-test", function () {
    submit($(this).closest("form"), "test", $(this));
  });
});
