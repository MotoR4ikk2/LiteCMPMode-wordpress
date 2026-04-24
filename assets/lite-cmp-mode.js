/* LiteCMPMode v1.3.0 — lite-cmp-mode.js
 * LiteSpeed Cache safe: вся логіка показу/приховування банера в JS,
 * PHP тільки рендерить HTML і виводить consent default.
 */
(function () {
    'use strict';

    // -------------------------------------------------------------------------
    // gtag helper
    // -------------------------------------------------------------------------
    function gtag() {
        window.dataLayer = window.dataLayer || [];
        window.dataLayer.push(arguments);
    }

    // -------------------------------------------------------------------------
    // Читаємо cookie з браузера (не з PHP — це важливо для LiteSpeed Cache)
    // -------------------------------------------------------------------------
    function getStoredConsent() {
        var match = document.cookie.match(/(?:^|;\s*)lite_cmp_consent=([^;]+)/);
        if (!match) return null;
        try {
            var data = JSON.parse(decodeURIComponent(match[1]));
            return (data && data.timestamp) ? data : null;
        } catch (e) {
            return null;
        }
    }

    // -------------------------------------------------------------------------
    // Відправляємо consent update в GTM / GA4
    // -------------------------------------------------------------------------
    function updateGoogleConsent(prefs) {
        gtag('consent', 'update', {
            'ad_storage':              prefs.marketing  ? 'granted' : 'denied',
            'ad_user_data':            prefs.marketing  ? 'granted' : 'denied',
            'ad_personalization':      prefs.marketing  ? 'granted' : 'denied',
            'analytics_storage':       prefs.analytics  ? 'granted' : 'denied',
            'functionality_storage':   prefs.functional ? 'granted' : 'denied',
            'personalization_storage': prefs.functional ? 'granted' : 'denied',
            'security_storage':        'granted',
        });

        window.dataLayer.push({
            'event':              'litecmp_consent_update',
            'consent_analytics':  prefs.analytics,
            'consent_marketing':  prefs.marketing,
            'consent_functional': prefs.functional,
        });
    }

    // -------------------------------------------------------------------------
    // Зберігаємо через AJAX
    // -------------------------------------------------------------------------
    function saveConsent(prefs, callback) {
        fetch(liteCmpData.ajaxUrl, {
            method:  'POST',
            headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
            body:    new URLSearchParams({
                action:    'litecmp_save_consent',
                nonce:     liteCmpData.nonce,
                analytics: prefs.analytics  ? '1' : '0',
                marketing: prefs.marketing  ? '1' : '0',
                functional:prefs.functional ? '1' : '0',
            }),
        })
        .then(function(r) { return r.json(); })
        .then(function(data) {
            if (data.success) {
                updateGoogleConsent(prefs);
                if (typeof callback === 'function') callback();
            }
        })
        .catch(function(err) {
            console.error('LiteCMPMode:', err);
        });
    }

    // -------------------------------------------------------------------------
    // Приховуємо банер з анімацією
    // -------------------------------------------------------------------------
    function hideBanner(el) {
        if (!el) return;
        el.classList.add('litecmp-banner--hidden');
        setTimeout(function() { el.remove(); }, 300);
    }

    // -------------------------------------------------------------------------
    // Визначаємо чи користувач з України
    // Використовуємо wpmlLang який PHP передав через wp_localize_script.
    // Це безпечно для кешу — wp_localize_script виводиться в inline скрипті
    // ПІСЛЯ закешованого HTML і завжди свіжий.
    // -------------------------------------------------------------------------
    async function getCountryCode() {
    // 1. Перевіряємо, чи ми вже знаємо країну в цій сесії
    let country = sessionStorage.getItem('litecmp_country');
    if (country) return country;

    try {
        // Запит до Cloudflare "trace" або зовнішнього API
        // Cloudflare повертає дані про з'єднання за цією адресою:
        const response = await fetch('https://www.cloudflare.com/cdn-cgi/trace');
        const data = await response.text();
        
        // Шукаємо рядок loc=UA у відповіді
        const locMatch = data.match(/loc=([A-Z]{2})/);
        country = locMatch ? locMatch[1] : 'unknown';
        
        sessionStorage.setItem('litecmp_country', country);
        return country;
    } catch (e) {
        return 'unknown';
    }
}

    // =========================================================================
    // СТАРТ
    // =========================================================================
    document.addEventListener('DOMContentLoaded', async function () {

        var stored = getStoredConsent();

        // --- Якщо згода вже є ---
        // PHP не знав про це (кеш), але ми знаємо з cookie браузера.
        // Відправляємо consent update і нічого не показуємо.
        if (stored) {
            updateGoogleConsent(stored);
            return;
        }

        // --- Згоди немає — показуємо потрібний банер ---
        var bannerFull   = document.getElementById('litecmp-banner');
        var bannerSimple = document.getElementById('litecmp-banner-simple');
		let country = await getCountryCode();
		console.log(country);
        if (country === 'UA') {
            // UA: простий інформаційний банер
            initSimpleBanner(bannerSimple, bannerFull);
        } else {
            // Інші країни: повний GDPR банер
            initFullBanner(bannerFull, bannerSimple);
        }

      
    });
    
     document.addEventListener('DOMContentLoaded',  function () {
        document.addEventListener('click', function(e) {
    const btn = e.target.closest('.litecmp-revoke-btn');
    
    if (!btn) return;

    e.preventDefault();

    document.cookie = 'lite_cmp_consent=; max-age=0; path=/';
    location.reload();
    });
     });
    

    // =========================================================================
    // Простий банер (UA)
    // =========================================================================
    function initSimpleBanner(bannerSimple, bannerFull) {
        if (!bannerSimple) return;

        // Показуємо простий, повний — видаляємо з DOM
        bannerSimple.style.display = '';
        if (bannerFull) bannerFull.remove();

        var btnAccept = document.getElementById('litecmp-accept-simple');

        if (btnAccept) {
            btnAccept.addEventListener('click', function() {
                // UA: приймаємо все автоматично (інформаційний банер)
                saveConsent(
                    { analytics: true, marketing: true, functional: true },
                    function() { hideBanner(bannerSimple); }
                );
            });
        }
    }

    // =========================================================================
    // Повний банер (GDPR)
    // =========================================================================
    function initFullBanner(bannerFull, bannerSimple) {
        if (!bannerFull) return;

        // Показуємо повний, простий — видаляємо з DOM
        bannerFull.style.display = '';
        if (bannerSimple) bannerSimple.remove();

        var settingsPanel = document.getElementById('litecmp-settings');
        var btnCustomize  = document.getElementById('litecmp-customize');
        var btnSave       = document.getElementById('litecmp-save-settings');
        var btnReject     = document.getElementById('litecmp-reject');
        var btnAcceptAll  = document.getElementById('litecmp-accept-all');

        // Прийняти всі
        if (btnAcceptAll) {
            btnAcceptAll.addEventListener('click', function() {
                saveConsent(
                    { analytics: true, marketing: true, functional: true },
                    function() { hideBanner(bannerFull); }
                );
            });
        }

        // Відхилити необов'язкові
        if (btnReject) {
            btnReject.addEventListener('click', function() {
                saveConsent(
                    { analytics: false, marketing: false, functional: false },
                    function() { hideBanner(bannerFull); }
                );
            });
        }

        // Показати налаштування
        if (btnCustomize) {
            btnCustomize.addEventListener('click', function() {
                settingsPanel.hidden = false;
                btnCustomize.hidden  = true;
                btnSave.hidden       = false;
                settingsPanel.focus();
            });
        }

        // Зберегти вибіркові налаштування
        if (btnSave) {
            btnSave.addEventListener('click', function() {
                var analytics  = document.getElementById('litecmp-analytics');
                var marketing  = document.getElementById('litecmp-marketing');
                var functional = document.getElementById('litecmp-functional');
                saveConsent(
                    {
                        analytics:  analytics  ? analytics.checked  : false,
                        marketing:  marketing  ? marketing.checked  : false,
                        functional: functional ? functional.checked : false,
                    },
                    function() { hideBanner(bannerFull); }
                );
            });
        }

        // ESC → відхиляємо необов'язкові
        document.addEventListener('keydown', function(e) {
            if (e.key === 'Escape' && document.getElementById('litecmp-banner')) {
                saveConsent(
                    { analytics: false, marketing: false, functional: false },
                    function() { hideBanner(bannerFull); }
                );
            }
        });
    }

})();