document.querySelectorAll('[data-challenge-refresh]').forEach(button => {
  button.addEventListener('click', () => {
    // Reload the current GET, including the password-reset token if present.
    // No answer is calculated or stored by the browser.
    window.location.reload();
  });
});
