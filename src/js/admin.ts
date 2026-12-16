declare global {
  interface Window {
    rekaiAdmin?: { alwaysTestMode?: boolean };
  }
}

document.addEventListener("DOMContentLoaded", () => {
  let modeValue = "";

  // Select all input elements with name="rekai_autocomplete_mode".
  document
    .querySelectorAll('input[name="rekai_autocomplete_mode"]')
    .forEach((element) => {
      // Add on select listener that calls changeAutocompleteMode with the value of the selected field.
      if (element instanceof HTMLInputElement) {
        if (element.checked) {
          modeValue = element.value;
        }
        element.addEventListener("change", () => {
          changeAutocompleteMode(element.value);
        });
      }
    });

  changeAutocompleteMode(modeValue);

  setTimeout(() => {
    document.getElementById("rekai-selector-section")?.classList.add("animate");
  }, 100);

  // "Send project ID and secret key only to logged-in users" only matters in test mode.
  // Sites outside production are always in test mode, whatever the setting says.
  const alwaysTestMode = window.rekaiAdmin?.alwaysTestMode === true;
  const testMode = document.getElementById("rekai_test_mode");
  const credentialsOption = document.getElementById(
    "rekai_credentials_logged_in_only",
  );
  if (
    testMode instanceof HTMLInputElement &&
    credentialsOption instanceof HTMLInputElement
  ) {
    const updateCredentialsOption = () => {
      const inactive = !alwaysTestMode && !testMode.checked;
      credentialsOption.disabled = inactive;
      credentialsOption
        .closest("tr")
        ?.classList.toggle("rekai-disabled", inactive);
    };
    testMode.addEventListener("change", updateCredentialsOption);
    updateCredentialsOption();

    // Disabled fields aren't submitted, which would save the setting as off.
    credentialsOption.form?.addEventListener("submit", () => {
      credentialsOption.disabled = false;
    });
  }

  // Select and loop over elements that have the "data-toggle-hide" attribute, and target the id equal to the value of the attribute.
  document.querySelectorAll("[data-toggle-hide]").forEach((element) => {
    element.addEventListener("click", () => {
      const targetId = element.getAttribute("data-toggle-hide");
      if (targetId) {
        const targetElement = document.getElementById(targetId);
        if (targetElement instanceof HTMLInputElement) {
          if (targetElement.type === "text") {
            targetElement.type = "password";
            element.classList.toggle("show", true);
          } else if (targetElement.type === "password") {
            targetElement.type = "text";
            element.classList.toggle("show", false);
          }
        }
      }
    });
  });
});

function changeAutocompleteMode(value: string) {
  document
    .getElementById("rekai-selector-section")
    ?.classList.toggle("show", value === "auto");
}

export {};
