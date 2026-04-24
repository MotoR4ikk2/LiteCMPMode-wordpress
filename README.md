# LiteCMPMode-wordpress
Легка платформа керування згодою з режимом Google Consent v2. Сумісність з GTM4WP, WPML та LiteSpeed ​​​​Cache.

## Що потрібно налаштувати вручну

### 1. GTM ID у lite-cmp-mode.php

Якщо використовуєш GTM4WP — нічого не треба. GTM4WP вставляє GTM сніпет автоматично.

### 2. Privacy Policy посилання

У файлі `lite-cmp-mode.php` знайди і заміни посилання:
```php
<a href="/privacy-policy/" target="_blank" rel="noopener">Детальніше</a>
```

### 3. Кнопка відкликання згоди у footer теми

Додай в `footer.php` або через widgets:
```html
<button class="litecmp-revoke-btn">Змінити налаштування cookies</button>
```

---

## Як це працює

```
<head> priority 1  → LiteCMPMode: gtag('consent', 'default', { все denied })
<head> priority 20 → GTM4WP: вставляє GTM сніпет
Сторінка завантажена → користувач бачить банер
Користувач натискає → gtag('consent', 'update', { відповідно до вибору })
GTM отримує update  → GA4 / Google Ads починають збирати дані ✅
```
## 2 окремі банери для UA та інших країн

```
Плагін визначає код країни за допомогою запиту на https://www.cloudflare.com/cdn-cgi/trace
І повертає банер в залежності від коду країни.

```


---

## Cookie

Плагін зберігає вибір у cookie `lite_cmp_consent` (JSON, 1 рік):

```json
{
    "necessary":  true,
    "analytics":  true,
    "marketing":  false,
    "functional": false,
    "timestamp":  1712345678,
    "version":    "1.0.0"
}
```

---

## Параметри Consent Mode v2

| Параметр | Керується через |
|---|---|
| `ad_storage` | marketing |
| `ad_user_data` | marketing |
| `ad_personalization` | marketing |
| `analytics_storage` | analytics |
| `functionality_storage` | functional |
| `personalization_storage` | functional |
| `security_storage` | завжди `granted` |

---

## GTM — налаштування тегів

В GTM для кожного тега встанови **Consent Settings**:

- **GA4** → `analytics_storage`
- **Google Ads** → `ad_storage` + `ad_user_data`
- **Facebook Pixel** → `ad_storage` + `ad_user_data`


