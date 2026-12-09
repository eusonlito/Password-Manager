[Castellano](readme.es.md)

### Password Manager

This application allows complete password management for multiple types of services (web, ssh, phones, wifi, etc ...).

The data of each application is stored encrypted in the database.

> **The encryption of this data is done using the value of `APP_KEY` as salt, so it is very important not to regenerate this key or you will lose access to all registered applications.**

> **Don't even think about installing this project in an environment without HTTPS protection**

The main features are:

* User Management.
* Team management.
* Access to applications limited by teams.
* Multiple types of data records.
* Encryption in database.
* Authentication by certificate and double factor with Google Authenticator.
* Using certificate, you can to disable password auth.
* Logged every time a user accesses, consults or updates an application.
* Allows private or shared applications.
* Limited access by country.
* It has a chrome extension that connects via API and directly accesses the credentials of the web you are visiting.
* API Password control on every different IP.

This project has an extension for Google Chrome that you can download at https://github.com/eusonlito/Password-Manager-Chrome

### Requirements

| Branch | PHP | Laravel | Use |
| --- | --- | --- | --- |
| `master` | 8.5.x | 13.x | New installations |
| [`8.1`](https://github.com/eusonlito/Password-Manager/tree/8.1) | 8.1.x | 10.50.5 | Existing installations only. PHP 8.1 and Laravel 10 are out of security support. |

- Apache2 (nginx does not support authentication with certificate limited to certain routes)
- PHP 8.5.x (php-curl php-imagick php-mbstring php-mysql php-zip)
- MySQL 8 for local installations, MariaDB 10.11 with Docker Compose
- ImageMagick

If the default version of your server is different from PHP 8.5 you must use the binary prefix to execute `composer` and `artisan`, for example:

```bash
php8.5 ./composer install --no-dev --optimize-autoloader --classmap-authoritative --ansi
```

```bash
php8.5 artisan key:generate
```

### Local Installation

1. Create the database in MySQL.

2. Clone the repository.

```bash
git clone https://github.com/eusonlito/Password-Manager.git
```

3. Copy the `.env.example` file as `.env` and fill in the necessary variables.

```bash
cp .env.example .env
```

4. Install composer dependencies (remember that we always use the PHP 8.5 binary).

```bash
./composer install --no-dev --optimize-autoloader --classmap-authoritative --ansi
```

5. Generate the application key. Remember to backup this key in a secure location (`.env` > `APP_KEY`).

```bash
php artisan key:generate
```

6. Regenerate the caches.

```bash
./composer artisan-cache
```

7. Launch the initial migration.

```bash
php artisan migrate
```

8. Launch the seeder.

```bash
php artisan db:seed --class=Database\\Seeders\\Database
```

9. Configure the cron task for the user related to the project:

```
* * * * * cd /var/www/password.domain.com && php artisan schedule:run >> storage/logs/artisan-schedule-run.log 2>&1
```

10. Create the main user.

```bash
php artisan user:create --email=user@domain.com --name=Admin --password=StrongPassword2 --admin
```

11. Configure the server for web access with `DOCUMENT_ROOT` in` public`.

12. Profit!

#### Upgrade

Before upgrading across major versions (for example from `2.0` / PHP 8.1 to `3.0` / PHP 8.5), back up your database, `storage/app/private`, and `.env` (preserving `APP_KEY`), and ensure PHP 8.5 with its required extensions is installed.

The platform update can be done with the `composer deploy` command executed by the user who manages that project (usually `www-data`). If the system default `php` binary is not PHP 8.5, prefix the command with `php8.5` (for example `php8.5 ./composer deploy`).

### Docker Installation

Currently only for testing (no certificate support).

1. Clone the repository

```bash
git clone https://github.com/eusonlito/Password-Manager.git
```

2. [OPTIONAL] Copy file `docker/.env.example` to `.env` and configure your own settings (set a unique `APP_KEY`, for example `base64:$(openssl rand -base64 32)`, and keep the file readable by container UID/GID 33 `www-data`, e.g. `sudo chgrp 33 .env && sudo chmod 640 .env`). If you skip this step on a clean installation, `./docker/build.sh` creates `.env` and generates a unique `APP_KEY` automatically.

```bash
cp docker/.env.example .env
```

3. [OPTIONAL] Copy file `docker/docker-compose.yml.example` to `docker/docker-compose.yml` and configure your own settings

```bash
cp docker/docker-compose.yml.example docker/docker-compose.yml
```

4. Build docker images (will ask for the sudo password)

```bash
./docker/build.sh
```

5. Start containers (will ask for the sudo password)

```bash
./docker/run.sh
```

6. Create the admin user (will ask for the sudo password)

```bash
./docker/user.sh
```

7. Open your web browser and goto http://localhost:8080

8. Remember to add a web server (apache2, nginx, etc...) as a proxy to add features as SSL.

#### Upgrade

Before rebuilding an existing installation, back up the database, `storage/app/private`, and `.env` (preserving your `APP_KEY`). Add the read-only volume `../.env:/app/.env:ro` and the attachments volume `../storage/app/private:/app/storage/app/private` to the app service in your local Compose file, and ensure `.env` on the host is readable by container `www-data` (UID/GID 33, e.g. `sudo chgrp 33 .env && sudo chmod 640 .env`).

If the previous container holds attachments inside its filesystem, create `./storage/app/private` and copy them out before recreating it:

* Upgrading from `2.0` (container `passwordmanager`): `docker cp passwordmanager:/var/www/passwordmanager/storage/app/private/. ./storage/app/private/`
* Upgrading from pre-`3.0` Compose (container `passwordmanager-app`): `docker cp passwordmanager-app:/app/storage/app/private/. ./storage/app/private/`

To upgrade MariaDB 10.4 to 10.11, make a logical dump and test restoring it into a new volume before replacing the old one.

If your existing installation was created with the old public template `APP_KEY`, startup will stop to protect your data. To rotate safely to a unique key:

1. Back up the database, `storage/app/private`, and `.env`.
2. Set `APP_PREVIOUS_KEYS` in `.env` to the old key and set `APP_KEY` to a newly generated random key (`base64:$(openssl rand -base64 32)`).
3. Start the containers and verify decryption with `docker exec -it passwordmanager-app su -s /bin/bash -c 'php artisan maintenance:encryption:reencrypt --dry-run' www-data`.
4. Re-encrypt all credentials and attachments with `docker exec -it passwordmanager-app su -s /bin/bash -c 'php artisan maintenance:encryption:reencrypt' www-data`.
5. Remove `APP_PREVIOUS_KEYS` from `.env` and restart the containers.

1. Update the project source

```bash
git pull
```

2. Build docker images (will ask for the sudo password)

```bash
./docker/build.sh
```

3. Start containers (will ask for the sudo password)

```bash
./docker/run.sh
```

4. Open your web browser and goto http://localhost:8080

### Certificate Authentication

In order to authenticate with a certificate, we must add the following configuration in Apache's `VirtualHost`:

```
<Location /user/profile/certificate>
        SSLVerifyClient require
        SSLVerifyDepth 2
        SSLOptions +StdEnvVars +ExportCertData +OptRenegotiate
</Location>

<Location /user/auth/certificate>
        SSLVerifyClient require
        SSLVerifyDepth 2
        SSLOptions +StdEnvVars +ExportCertData +OptRenegotiate
</Location>

SSLCACertificateFile /var/www/password.domain.com/resources/certificates/certificates.pem
```

The `/user/profile/certificate` location allows obtaining the certificate identifier automatically from the user profile itself, and `/user/auth/certificate` is the authentication path by certificate.

The `OptRenegotiate` option allows Apache to independently renegotiate the connection per path, something that nginx does not support.

### Commands

Create User:

```bash
php artisan user:create {--email=} {--name=} {--password=} {--admin} {--readonly} {--teams=}
```

User update:

```bash
php artisan user:update {--id=} {--email=} {--name=} {--password=} {--certificate=} {--tfa_enabled=} {--admin=} {--readonly=} {--enabled=} {--teams=}
```

### Help!

I need help to improve english translations on this project.

Default locale files are located in [`resources/lang/es`](resources/lang/es) and should be translated into [`resources/lang/en`](resources/lang/en).

Also, I need to improve the [English Readme](readme.md).

Thanks!

### Screenshots

![Password-Manager](https://user-images.githubusercontent.com/644551/128019854-2d313657-29ec-48e8-bb8e-9802eb05858f.png)

![Password-Manager](https://user-images.githubusercontent.com/644551/128019842-4ea81ac4-a8c3-405a-92d5-d174b5997b93.png)

![Password-Manager](https://user-images.githubusercontent.com/644551/128019852-94612c82-03a3-4328-91d7-0c1c918056aa.png)

![Password-Manager](https://user-images.githubusercontent.com/644551/128019851-1b6f845a-c5cf-4870-b056-d86c1b9d46e2.png)

![Password-Manager](https://user-images.githubusercontent.com/644551/128019849-c63330dc-0c19-4ea6-90fe-c519c5b91091.png)

![Password-Manager](https://user-images.githubusercontent.com/644551/128019846-f44500b9-302b-47e6-91df-afe8918c732d.png)

![Password-Manager](https://user-images.githubusercontent.com/644551/128019845-03d88565-71e1-4cff-85a4-5c41042c72d6.png)

![Password-Manager](https://user-images.githubusercontent.com/644551/128019834-9ac49dbc-fcab-4129-aeea-8ca0906c99db.png)

![Password-Manager](https://user-images.githubusercontent.com/644551/128019829-8015cb2e-db1a-4100-8a0d-088e5e17411a.png)

![Password-Manager](https://user-images.githubusercontent.com/644551/128019826-dc34723b-e446-4541-b14c-36d7b4b81e16.png)

![Password-Manager](https://user-images.githubusercontent.com/644551/128019838-9bad81b4-1e9b-4591-a8c1-44193130a117.png)

![Password-Manager](https://user-images.githubusercontent.com/644551/128019844-f74e3b26-57fa-48b9-8849-0410f8e0b99b.png)
