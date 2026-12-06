(function () {
  function bindPasswordToggles(root) {
    (root || document).querySelectorAll("[data-tb-password]").forEach(function (wrap) {
      var input = wrap.querySelector("input");
      var btn = wrap.querySelector("[data-tb-toggle]");
      if (!input || !btn || btn.dataset.bound === "1") return;
      btn.dataset.bound = "1";
      btn.addEventListener("click", function () {
        var show = input.type === "password";
        input.type = show ? "text" : "password";
        btn.setAttribute("aria-label", show ? "Hide password" : "Show password");
        btn.setAttribute("aria-pressed", show ? "true" : "false");
        var icon = btn.querySelector("i");
        if (icon) {
          icon.classList.toggle("fa-eye", !show);
          icon.classList.toggle("fa-eye-slash", show);
        }
      });
    });
  }

  document.addEventListener("DOMContentLoaded", function () {
    bindPasswordToggles(document);
  });

  window.tbBindPasswordToggles = bindPasswordToggles;
})();
