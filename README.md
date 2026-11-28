# Moodle on Docker for EC2

A minimal self-hosted Moodle deployment using Moodle 5.3.1, PHP 8.3, MariaDB 11.4, and Caddy for automatic HTTPS. The image includes the Steadyframe Academy child theme, based on Moodle Boost. Moodle's code is baked into the image; Moodle data and database files use persistent Docker volumes.

## Requirements

- An Ubuntu 24.04 EC2 instance with a public IPv4 address and Docker Engine plus the Docker Compose plugin.
- A DNS name with an `A` record pointing to the instance. Do not start the public deployment until DNS resolves to it.
- An EC2 security group allowing inbound TCP 80 and 443. Restrict SSH (TCP 22) to your own IP. Do not open the database port.
- Enough disk space for the Moodle image, database, and uploaded course files.

## Configure and launch

On the instance, clone this repository and enter its directory:

```sh
git clone https://github.com/mehtaaditya/moodle-docker-ec2.git
cd moodle-docker-ec2
cp .env.example .env
```

Edit `.env`: set `SITE_DOMAIN` to the DNS name and replace both database passwords with different, long random values. For example, generate a password with `openssl rand -base64 36`. Keep `.env` private; it is ignored by Git.

Build and start the web application:

```sh
docker compose up -d --build
docker compose ps
docker compose logs -f caddy moodle
```

Visit `https://<your-domain>` and complete Moodle's first-run setup. On the first admin page load, Moodle will detect and install the included Steadyframe Academy theme. Then select **Site administration > Appearance > Themes > Theme selector** and apply **Steadyframe Academy**. Caddy obtains and renews the TLS certificate automatically. The DNS record must resolve publicly, and ports 80 and 443 must be reachable for certificate issuance.

After completing setup, start Moodle's scheduled task runner:

```sh
docker compose --profile cron up -d
```

To install the included theme on an already configured instance, rebuild the Moodle image and run Moodle's upgrade step before selecting the theme:

```sh
docker compose up -d --build moodle
docker compose exec --user www-data moodle php admin/cli/upgrade.php --non-interactive
docker compose exec --user www-data moodle php admin/cli/purge_caches.php
```

## Operations

```sh
docker compose logs -f moodle
docker compose pull db caddy
docker compose up -d --build
```

The database, Moodle uploads, and Caddy certificates survive container replacement in named volumes. Back up `dbdata` and `moodledata` together before upgrades or other maintenance. Store backups outside this instance; a Docker volume is not a backup.

For an update, first take and verify a backup, then update the Moodle version in both build-argument entries in `docker-compose.yml`, rebuild the image, and follow Moodle's supported upgrade path. Do not remove the named volumes when replacing containers.

## Course cover artwork

Original cover images for AI Foundations, IT Security, and Finance are in `assets/course-covers/`. The matching covers have been uploaded to the local Moodle courses. Course records and uploaded images are stored in Moodle's persistent data, not baked into the Docker image; upload the matching PNG under each course's **Settings > Course image** on a fresh instance.

## Security notes

- The database is not published to the host or internet; only Caddy publishes ports 80 and 443.
- Use HTTPS for the Moodle site URL. Caddy redirects HTTP to HTTPS and Moodle is configured to trust the TLS-terminating reverse proxy and use secure, HttpOnly, SameSite=Lax session cookies.
- Never commit `.env`, private keys, or backups. The supplied `.env.example` contains placeholders only.
- Pin and review image versions before upgrading. Keep the operating system, Docker, Moodle, and database patched.

Moodle is distributed under the GNU GPL. Review the official Moodle installation and upgrade documentation before production use.
