  <?php
  // Si el header global abrió <main>, ciérralo aquí
  if (!empty($WRAP_MAIN) && $WRAP_MAIN !== 'none') {
    echo '</main>';
  }
  // Views/Templates/footer.php (al inicio del archivo)
  if (!empty($GLOBALS['TPL_FOOTER_RENDERED'])) {
    return;
  }
  $GLOBALS['TPL_FOOTER_RENDERED'] = true;

  ?>

  <!-- JS de terceros -->
  <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
  <script src="https://cdn.jsdelivr.net/npm/chart.js@4.4.1/dist/chart.umd.min.js"></script>
  <script src="https://cdn.jsdelivr.net/npm/sweetalert2@11"></script>
  <script src="https://cdn.jsdelivr.net/npm/swiper/swiper-bundle.min.js"></script>
  <script src="https://cdn.jsdelivr.net/npm/glightbox/dist/js/glightbox.min.js"></script>
  <script src="https://cdn.jsdelivr.net/npm/aos@2.3.4/dist/aos.js"></script>
  <!-- Quill (si lo usas) -->
  <script defer src="https://cdn.jsdelivr.net/npm/quill@1.3.7/dist/quill.min.js"></script>
  <script>
    AOS.init({
      duration: 800,
      once: true
    });
  </script>


  <!-- JS globales propios -->
  <script src="<?= BASE_URL ?>Assets/js/menusAuth.js?v=<?= time() ?>" defer></script>
  <script src="<?= BASE_URL ?>Assets/js/home.js?v=<?= time() ?>" defer></script>
  <!-- En tu layout Admin, tras Bootstrap JS -->
  
  <script src="<?= BASE_URL ?>Assets/js/mensajes.js?v=<?= time() ?>" defer></script>

  <!-- Script específico de la página -->


  <!-- Alertas globales (SweetAlert2) -->
  <?php if (!empty($_SESSION['alert'])): ?>
    <script>
      Swal.fire({
        icon: '<?= $_SESSION['alert']['icon'] ?>',
        title: '<?= $_SESSION['alert']['title'] ?>',
        text: '<?= $_SESSION['alert']['text'] ?>'
      });
    </script>
  <?php unset($_SESSION['alert']);
  endif; ?>
  

  </body>

  </html>