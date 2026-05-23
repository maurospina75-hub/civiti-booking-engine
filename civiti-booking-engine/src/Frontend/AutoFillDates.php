<?php
namespace Civiti\BookingEngine\Frontend;

class AutoFillDates {

    public function hooks() {
        // Iniettiamo gli script a piè di pagina
        add_action('wp_footer', [$this, 'inject_scripts'], 99);
    }

    public function inject_scripts() {
        // 1. SCRIPT PER LA PAGINA DEI RISULTATI (Il "Postino")
        // Se non siamo su una pagina singola, supponiamo di essere nei risultati o nella home
        if (!is_singular(['room', 'tour', 'event', 'cooking_class', 'diving', 'wellness', 'trekking'])) {
            ?>
            <script>
            document.addEventListener('DOMContentLoaded', function() {
                const urlParams = window.location.search;
                if (!urlParams) return; // Se l'URL non ha date, ci fermiamo
                
                // Questi sono i "percorsi" (slug) dei nostri prodotti
                const civitiSlugs = ['/room/', '/tour/', '/event/', '/cooking_class/', '/diving/', '/wellness/', '/trekking/'];
                const allLinks = document.querySelectorAll('a');

                allLinks.forEach(link => {
                    let href = link.getAttribute('href');
                    if (!href) return;

                    // Controlliamo se il link punta a una delle nostre camere/attività
                    let isProductLink = civitiSlugs.some(slug => href.includes(slug));
                    
                    if (isProductLink) {
                        try {
                            let linkUrl = new URL(href, window.location.origin);
                            let currentParams = new URLSearchParams(urlParams);
                            
                            // Aggiungiamo le date e gli ospiti al link di Kadence/Elementor
                            currentParams.forEach((value, key) => {
                                linkUrl.searchParams.set(key, value);
                            });
                            
                            link.setAttribute('href', linkUrl.toString());
                        } catch(e) {}
                    }
                });
            });
            </script>
            <?php
        }

        // 2. SCRIPT PER LA PAGINA DEL SINGOLO PRODOTTO (L'Auto-compilatore)
        if (is_singular(['room', 'tour', 'event', 'cooking_class', 'diving', 'wellness', 'trekking'])) {
            ?>
            <script>
            document.addEventListener('DOMContentLoaded', function() {
                const params = new URLSearchParams(window.location.search);
                if (!params.has('start_date')) return;

                const checkinField = document.querySelector('input[name="start_date"], #civiti-checkin');
                const checkoutField = document.querySelector('input[name="end_date"], #civiti-checkout');
                const adultsField = document.querySelector('input[name="adults"]');
                const childrenField = document.querySelector('input[name="children"]');

                if (checkinField) {
                    if (checkinField._flatpickr) checkinField._flatpickr.setDate(params.get('start_date'));
                    else checkinField.value = params.get('start_date');
                }

                if (checkoutField && params.has('end_date')) {
                    if (checkoutField._flatpickr) checkoutField._flatpickr.setDate(params.get('end_date'));
                    else checkoutField.value = params.get('end_date');
                }

                if (adultsField && params.has('adults')) adultsField.value = params.get('adults');
                if (childrenField && params.has('children')) childrenField.value = params.get('children');
            });
            </script>
            <?php
        }
    }
}