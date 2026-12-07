# DriveEase local installation

This project may be an existing local installation with customer records and uploaded files. Preserve the current MySQL database and private files under `backend/storage` when updating it. For a fresh installation, follow these steps:

1. Install XAMPP and start **Apache** and **MySQL**.
2. Place the `DriveEase` folder inside `C:\xampp\htdocs\`.
3. In phpMyAdmin, create a database named `driveease_db` with `utf8mb4_unicode_ci` collation.
4. Import `database/schema.sql`, then import `database/roles.sql` into `driveease_db`.
5. Open PowerShell in the DriveEase folder and create the first administrator:

   ```powershell
   C:\xampp\php\php.exe backend\cli\create-local-admin.php admin@example.com "Choose-a-strong-password" "Admin" "User"
   ```

6. Visit `http://localhost/DriveEase/` and sign in.
7. To enable automatic reminders and missed-pickup cancellation, run `Install-DriveEaseLifecycleTask.ps1` from PowerShell.

The default local database connection is MySQL user `root` with an empty password. If your XAMPP MySQL configuration differs, set `DRIVEEASE_DB_HOST`, `DRIVEEASE_DB_PORT`, `DRIVEEASE_DB_NAME`, `DRIVEEASE_DB_USER`, and `DRIVEEASE_DB_PASSWORD` in the environment inherited by Apache.

For upgrades, recovery, and workflow details, see [Setup and recovery](docs/SETUP-AND-RECOVERY.md), [Operations upgrade](docs/OPERATIONS-UPGRADE.md), and [Workflows](docs/WORKFLOWS.md). Never import the empty schema over an existing business database.
