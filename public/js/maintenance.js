/*
 * Maintenance page (errors/503.blade.php): `php artisan down --render`
 * renders the page once, in the console's language, and that one copy
 * answers every address. The page carries itself in each other language
 * as data (script#maintenance-pages); when the address starts with such a
 * language's prefix (/en/…), the document is swapped for that copy.
 * Loaded in the head without defer, so the first paint is already hidden.
 */
(function () {
  var match = location.pathname.match(/^\/([a-z]{2})(\/|$)/);
  if (!match) return;
  var data = document.getElementById('maintenance-pages');
  var page = data ? JSON.parse(data.textContent)[match[1]] : null;
  if (!page) return;
  document.documentElement.style.visibility = 'hidden';
  document.addEventListener('DOMContentLoaded', function () {
    document.open();
    document.write(page);
    document.close();
  });
})();
