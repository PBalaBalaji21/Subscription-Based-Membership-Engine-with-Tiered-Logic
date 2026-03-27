# NexusPlan — Subscription-Based Membership Engine
> **Stack:** HTML5 · CSS3 · ES6 · PHP · MySQL · XAMPP

---

## 📁 Project Structure

```
membership_engine/
├── index.html              ← Single-page frontend (all UI)
├── .htaccess               ← Apache URL rewriting
├── config/
│   └── db.php              ← PDO connection (edit credentials here)
├── api/
│   └── index.php           ← Unified REST API router
└── database/
    └── schema.sql          ← Full DB schema + seed data
```

---

## ⚡ Quick Setup (XAMPP)

### 1. Place files
Copy the `membership_engine/` folder into:
```
C:\xampp\htdocs\membership_engine\
```

### 2. Start XAMPP
- Start **Apache** and **MySQL** from the XAMPP Control Panel.

### 3. Import database
- Open **phpMyAdmin** → `http://localhost/phpmyadmin`
- Click **Import** → choose `database/schema.sql`
- Click **Go**

### 4. Configure DB credentials *(if needed)*
Edit `config/db.php`:
```php
define('DB_USER', 'root');   // your MySQL username
define('DB_PASS', '');       // your MySQL password
```

### 5. Enable mod_rewrite
In `C:\xampp\apache\conf\httpd.conf`, ensure:
```
LoadModule rewrite_module modules/mod_rewrite.so
```
And for htdocs, `AllowOverride All`.

### 6. Open the app
```
http://localhost/membership_engine/
```

---

## 🔑 API Endpoints

| Method | Endpoint            | Auth | Description              |
|--------|---------------------|------|--------------------------|
| POST   | /api/register       | ✗    | Register new user        |
| POST   | /api/login          | ✗    | Login                    |
| POST   | /api/logout         | ✓    | Logout                   |
| GET    | /api/me             | ✓    | Current user + sub info  |
| GET    | /api/tiers          | ✗    | All membership tiers     |
| POST   | /api/subscribe      | ✓    | Subscribe to a tier      |
| POST   | /api/cancel         | ✓    | Cancel subscription      |
| GET    | /api/invoices       | ✓    | Billing history          |
| GET    | /api/admin/stats    | ✓    | Platform stats           |
| GET    | /api/admin/users    | ✓    | All users list           |
| GET    | /api/admin/audit    | ✓    | Audit log                |

---

## 🏷️ Default Tiers

| Tier       | Price     | Seats  | Highlight              |
|------------|-----------|--------|------------------------|
| Free       | $0/mo     | 1      | Entry-level access     |
| Pro        | $19.99/mo | 1      | Analytics + API boost  |
| Team       | $49.99/mo | 10     | Collaboration tools    |
| Enterprise | Custom    | ∞      | SSO, SLA, white-label  |

---

## 🔐 Security Notes

- Passwords are hashed with PHP `password_hash()` (bcrypt)
- All DB queries use PDO prepared statements (SQL injection safe)
- `config/db.php` is blocked from direct HTTP access via `.htaccess`
- **For production:** use HTTPS, add CSRF tokens, and replace the 
  placeholder Stripe IDs with a real payment gateway

---

## 🌐 Admin Access

The **first registered user (id=1)** sees the Admin Panel in the sidebar.
To change this logic, edit `index.html`:
```js
if (res.user.id === 1) document.getElementById('admin-nav-section').style.display = 'block';
```
Replace with a proper role column check from the DB for production.

---

## 💡 Extending

- **Payment gateway:** replace the invoice insert in `/api/subscribe` with Stripe Checkout
- **Email notifications:** add PHPMailer after subscription changes
- **Roles/permissions:** add a `role` column to `users` table
- **Yearly billing:** toggle `billing` field on tiers and adjust `renews_at` calculation
