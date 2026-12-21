(function () {
  const root = document.documentElement;
  let savedTheme = null;
  try {
    savedTheme = localStorage.getItem('toko-theme');
  } catch (error) {
    savedTheme = null;
  }
  root.dataset.theme = savedTheme === 'dark' ? 'dark' : 'light';

  function updateThemeButton() {
    const button = document.querySelector('[data-theme-toggle]');
    if (!button) return;
    const darkMode = root.dataset.theme === 'dark';
    button.setAttribute('aria-pressed', String(darkMode));
    button.innerHTML = darkMode
      ? '<i class="bi bi-sun" aria-hidden="true"></i> Terang'
      : '<i class="bi bi-moon-stars" aria-hidden="true"></i> Gelap';
  }

  document.addEventListener('click', function (event) {
    const button = event.target.closest('[data-theme-toggle]');
    if (!button) return;
    root.dataset.theme = root.dataset.theme === 'dark' ? 'light' : 'dark';
    try {
      localStorage.setItem('toko-theme', root.dataset.theme);
    } catch (error) {
      // Theme still changes for this page when browser storage is unavailable.
    }
    updateThemeButton();
  });

  document.addEventListener('DOMContentLoaded', updateThemeButton);
})();
