jQuery(document).ready(function ($) {
  let handlingNavigation = false;

  function handleNavigation(e) {
    if (!window.DAAP_isDirty) return;

    // Skip if this is already being handled
    if (handlingNavigation) return;

    // Skip anchor links, JavaScript links, and same-page hashes
    const href = $(this).attr("href");
    if (!href || href === "#" || href.startsWith("javascript:")) return;

    // Skip download links
    if ($(this).attr("download")) return;

    // Skip links that open in new tabs
    if ($(this).attr("target") === "_blank") return;

    handlingNavigation = true;

    if (!confirm("You have unsaved changes. Are you sure you want to leave?")) {
      e.preventDefault();
      e.stopImmediatePropagation();
    }

    setTimeout(() => {
      handlingNavigation = false;
    }, 10);
  }

  $(document).on("click", "a", handleNavigation);

  window.addEventListener("beforeunload", function (e) {
    const isDirty = window.DAAP_isDirty;

    if (isDirty && !handlingNavigation) {
      e.preventDefault();
      e.returnValue =
        "You have unsaved changes. Are you sure you want to leave?";
      return e.returnValue;
    }
  });
});
