document.addEventListener("DOMContentLoaded", function () {
    // Slider de imágenes
    new Swiper(".mySwiper", {
        slidesPerView: 3,
        spaceBetween: 20,
        loop: true,
        pagination: { el: ".swiper-pagination", clickable: true },
        navigation: { nextEl: ".swiper-button-next", prevEl: ".swiper-button-prev" },
        breakpoints: {
            320: { slidesPerView: 1 },
            768: { slidesPerView: 2 },
            1024: { slidesPerView: 3 }
        }
    });

    // Slider de videos
    new Swiper(".mySwiperVideos", {
        slidesPerView: 2,
        spaceBetween: 20,
        loop: true,
        autoHeight: true, // <-- Esto ajusta la altura según cada slide
        pagination: { el: ".swiper-pagination", clickable: true },
        navigation: { nextEl: ".swiper-button-next", prevEl: ".swiper-button-prev" },
        breakpoints: {
            320: { slidesPerView: 1 },
            768: { slidesPerView: 1 },
            1024: { slidesPerView: 2 }
        }
    });


    // Lightbox para imágenes y videos
    GLightbox({ selector: ".glightbox" });

    // Si el usuario YA está autenticado, no aplicamos restricciones
    if (window.IS_AUTH) return;

    // Solo si NO está autenticado, interceptamos los menús
    document.querySelectorAll('[data-action="auth-required"]').forEach(el => {
        el.addEventListener('click', (e) => {
            e.preventDefault();
            Swal.fire({
                title: 'Acceso restringido',
                text: 'Para ver este contenido necesitas iniciar sesión o registrarte.',
                icon: 'info',
                showCancelButton: true,
                confirmButtonText: 'Iniciar sesión',
                cancelButtonText: 'Registrarme',
                reverseButtons: true
            }).then((res) => {
                if (res.isConfirmed) {
                    window.location.href = window.BASE_URL + 'Auth/login';
                } else if (res.dismiss === Swal.DismissReason.cancel) {
                    window.location.href = window.BASE_URL + 'Auth/register';
                }
            });
        });
    });
    document.querySelectorAll('[data-action="auth-required"]').forEach(el => {
        el.addEventListener("click", e => {
            e.preventDefault(); // evita navegación
            Swal.fire({
                title: "Acceso restringido",
                text: "Para ver este contenido necesitas iniciar sesión o registrarte.",
                icon: "warning",
                showCancelButton: true,
                confirmButtonText: "Iniciar sesión",
                cancelButtonText: "Registrarse",
                reverseButtons: true
            }).then(result => {
                if (result.isConfirmed) {
                    window.location.href = BASE_URL + "Auth/login";
                } else if (result.dismiss === Swal.DismissReason.cancel) {
                    window.location.href = BASE_URL + "Auth/register";
                }
            });
        });
    });

});
