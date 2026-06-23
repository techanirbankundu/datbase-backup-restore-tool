# Database Backup & Restoration Client - User Guide

A compact, modern, desktop-style web application built in PHP to manage backups and restorations for **MySQL** and **PostgreSQL** databases. It supports backing up local and remote (production/VPS) databases using host CLI utilities or Docker.

---

## Features

- **Dual Database Support**: Fully compatible with MySQL and PostgreSQL.
- **Three Execution Modes**:
  - **Local CLI**: Runs `mysqldump` / `mysql` or `pg_dump` / `psql` locally.
  - **Docker Exec**: Dumps/restores directly from an active database container.
  - **Docker Tool**: Spins up temporary container tools to connect to external/remote databases (ideal if you don't have database utilities installed on your host machine).
- **Connection Profiles**: Save credentials for multiple environments (e.g. *Production MySQL*, *Staging Postgres*, *Local Dev*) and switch between them instantly.
- **Dedicated Restoration Dashboard**: Upload local `.sql` files and import them directly into your databases.
- **Execution Console**: Real-time logging of shell stdout, stderr, and transaction responses.

---

## Requirements

1. **Web Server**: Apache with PHP 8.x (e.g. XAMPP).
2. **Docker** (Optional, but highly recommended for Docker Exec/Tool modes).
3. **CLI Utilities** (Optional, only required if using the **Local CLI** mode).
4. **Permissions**: The web server must have write permissions for the `backups/` subdirectory.

---

## Getting Started

1. Place the project files under your Apache web root directory (e.g., `C:\xampp-php8\htdocs\db_backups`).
2. Start Apache (e.g., via the XAMPP Control Panel).
3. Open your browser and navigate to:
   ```text
   http://localhost/db_backups/index.php
   ```

---

## How to Use

### 1. Managing Connection Profiles
To avoid typing database details every time:
* **Save a Profile**: Fill in the database type, host, port, username, password, and database name. Click the **`+` (Add)** icon next to the profile dropdown, type a name (e.g. `Prod MySQL`), and click OK.
* **Load a Profile**: Select the profile from the dropdown list. The credentials form and theme color will update instantly.
* **Delete a Profile**: Select the profile and click the **Trash** icon.

### 2. Performing Database Backups
1. Go to the **Backup Database** page.
2. Select your connection profile or enter the credentials.
3. Choose the **Backup Execution Mode**:
   - Use **Local CLI** if you have `mysqldump`/`pg_dump` on your host path.
   - Use **Docker Exec** if your database is running inside a Docker container (enter the exact container name).
   - Use **Docker Tool** if you have Docker installed but want to connect to a remote VPS or localhost database.
4. Click **Run Database Backup**.
5. Once complete, the backup will appear in the **Backup History** table on the right. You can download the `.sql` file or delete it.

### 3. Restoring Database Backups (Standalone Page)
1. Go to the **Restore Database** page using the top navigation bar.
2. Select your connection profile (or fill in credentials).
3. Select your local `.sql` backup file under **Upload and Import**.
4. Click **Upload & Restore Database**.
5. Confirm the warning prompt. The file will upload and stream directly into the database client. You can watch the execution logs in the console panel below.

---

## Security Recommendations for Production

If deploying this script on a live production server/VPS, implement the following security measures:
1. **Restrict Access**: Restrict dashboard access using basic authentication. You can create an `.htaccess` and `.htpasswd` file in the directory:
   ```apache
   AuthType Basic
   AuthName "Restricted Access"
   AuthUserFile /path/to/.htpasswd
   Require valid-user
   ```
2. **Secure the Backups Directory**: Deny public web access to the `backups/` folder by creating a `.htaccess` file inside `backups/` with:
   ```apache
   Deny from all
   ```
3. **Disable Shell Execution (If unused)**: If you only use this locally, do not expose this directory to the public internet, as it uses `proc_open` to run shell commands.
