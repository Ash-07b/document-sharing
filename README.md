# DocShare — Document Sharing Platform
## Setup Guide (XAMPP)

### 1. Copy Files
Place the entire `document_sharing/` folder into:
```
C:\xampp\htdocs\document_sharing\
```

### 2. Start XAMPP
- Start **Apache** and **MySQL** in the XAMPP Control Panel.

### 3. Open in Browser
```
http://localhost/document_sharing/
```
The PHP code will **automatically create** the `document_sharing` database and all tables on first load — no manual setup required.

### 4. Create the Uploads Directory (if not auto-created)
The app creates `uploads/` automatically, but if you see permission errors, manually create:
```
C:\xampp\htdocs\document_sharing\uploads\
```
and ensure it is writable by Apache.

---

## File Structure
```
document_sharing/
├── index.php          ← Redirect to login/dashboard
├── db.php             ← Database creation + connection
├── style.css          ← Shared stylesheet
├── nav.php            ← Sidebar navigation include
├── login.php          ← Login screen
├── register.php       ← User registration
├── dashboard.php      ← Main dashboard
├── upload.php         ← Upload + manage files
├── share.php          ← Share files with users
├── permissions.php    ← Manage share permissions
├── download.php       ← View & download files
├── profile.php        ← User profile & stats
├── logout.php         ← Session logout
└── uploads/           ← Uploaded files (auto-created)
```

---

## Database (auto-created)

**Database:** `document_sharing`

| Table    | Key Columns |
|----------|-------------|
| `users`  | id, name, email, password (hashed) |
| `files`  | id, user_id, file_name, file_path, file_size, file_type, uploaded_at |
| `shares` | id, file_id, shared_by, shared_with, permission (view/download), shared_at |

---

## Features
- ✅ Auto-creates database and tables in PHP
- ✅ User registration with `password_hash()` / `password_verify()`
- ✅ PHP session authentication
- ✅ File upload with type & size validation (max 5 MB)
- ✅ Drag-and-drop upload with progress bar
- ✅ Share files by email or user ID
- ✅ View / Download permission levels enforced server-side
- ✅ In-browser file preview for PDF, images, text
- ✅ Permission management (update or revoke shares)
- ✅ File search
- ✅ File deletion (owner only)
- ✅ Profile editing + password change
- ✅ Prepared statements throughout (SQL injection prevention)
- ✅ Logout with full session destruction

---

## Default Credentials
No default accounts — register via `register.php`.

## Security Notes
- All file downloads are served through `download.php` which validates permissions before streaming
- Direct access to `uploads/` directory is possible — for production, move uploads outside the web root and serve exclusively via PHP, or add an `.htaccess` deny rule:
```apache
# uploads/.htaccess
Options -Indexes
deny from all
```
