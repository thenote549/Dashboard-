(function () {
  document.addEventListener('DOMContentLoaded', function () {
    var hash = window.location.hash;
    if (hash && document.querySelector(hash)) {
      document.querySelector(hash).scrollIntoView({ behavior: 'smooth', block: 'start' });
    }
  });
})();
