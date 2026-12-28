"use strict";

document.querySelectorAll("[data-print]").forEach((button) => {
  button.addEventListener("click", () => window.print());
});

document.querySelectorAll("[data-password-toggle]").forEach((button) => {
  const input = document.getElementById(button.getAttribute("aria-controls"));
  if (!(input instanceof HTMLInputElement)) return;
  const showIcon = button.querySelector(".password-icon-show");
  const hideIcon = button.querySelector(".password-icon-hide");

  button.addEventListener("click", () => {
    const isVisible = input.type === "text";
    input.type = isVisible ? "password" : "text";
    if (showIcon && hideIcon) {
      showIcon.hidden = !isVisible;
      hideIcon.hidden = isVisible;
    }
    button.setAttribute(
      "aria-label",
      `${isVisible ? "Show" : "Hide"} password`,
    );
    button.setAttribute("aria-pressed", String(!isVisible));
  });
});

document.addEventListener("submit", (event) => {
  const form = event.target;
  if (!(form instanceof HTMLFormElement)) return;
  const message = event.submitter?.dataset.confirm || form.dataset.confirm;
  if (message && !window.confirm(message)) event.preventDefault();
});

document.querySelectorAll("[data-question-type]").forEach((select) => {
  const form = select.closest("form");
  const update = () => {
    const options = form?.querySelector("[data-options]");
    if (!options) return;
    const enabled = select.value === "mcq";
    options.hidden = !enabled;
    options.querySelectorAll("input").forEach((input) => {
      input.required = enabled;
    });
  };
  select.addEventListener("change", update);
  update();
});

const timer = document.getElementById("exam-timer");
if (timer) {
  const form = document.getElementById("exam-form");
  const deadline = Number(timer.dataset.deadline) * 1000;
  let submitted = false;
  const update = () => {
    const seconds = Math.max(0, Math.ceil((deadline - Date.now()) / 1000));
    const minutes = Math.floor(seconds / 60);
    const remainder = seconds % 60;
    timer.textContent = `${String(minutes).padStart(2, "0")}:${String(remainder).padStart(2, "0")}`;
    if (seconds <= 0 && !submitted) {
      submitted = true;
      if (form) {
        const task = form.querySelector('input[name="task"]');
        if (task) task.value = "submit";
        form.requestSubmit();
      }
    }
  };
  update();
  window.setInterval(update, 1000);
}
