# Putting Cafe POS on a VPS

For Ubuntu 24.04. Point your domain's A record at the server first. **HTTPS is required**: browsers only allow
offline selling and installing the app on https.

## First time

```bash
sudo apt install nginx mariadb-server certbot python3-certbot-nginx unzip git composer npm \
  php8.3-fpm php8.3-cli php8.3-mysql php8.3-gd php8.3-zip php8.3-mbstring php8.3-xml php8.3-curl php8.3-intl
node -v   # Vite needs 20.19 or newer; install a current Node if this is older

sudo mysql -e "CREATE DATABASE cafe_pos CHARACTER SET utf8mb4;
  CREATE USER 'cafe_pos'@'127.0.0.1' IDENTIFIED BY 'A-LONG-PASSWORD';
  GRANT ALL ON cafe_pos.* TO 'cafe_pos'@'127.0.0.1';"

sudo git clone <this repository> /var/www/cafe-pos && cd /var/www/cafe-pos
sudo chown -R $USER:www-data . && cp .env.example .env
```

Edit `.env`: `APP_ENV=production`, `APP_DEBUG=false`, `APP_URL=https://your-domain`, `DB_PASSWORD=...`. Then:

```bash
composer install --no-dev --optimize-autoloader
php artisan key:generate && php artisan storage:link
php artisan migrate --force
php artisan db:seed --class=WatanMenuSeeder --force   # the printed menu; skips itself if products exist
npm ci && npm run build
php artisan optimize
sudo chown -R www-data:www-data storage bootstrap/cache
sudo -u www-data php artisan app:admin owner --name="Your Name"   # asks for a password

sudo cp deploy/nginx.conf /etc/nginx/sites-available/cafe-pos      # edit the domain
sudo ln -s /etc/nginx/sites-available/cafe-pos /etc/nginx/sites-enabled/ && sudo nginx -t && sudo systemctl reload nginx
sudo certbot --nginx -d your-domain
```

In `/etc/php/8.3/fpm/php.ini` set `upload_max_filesize = 512M` and `post_max_size = 512M`, then `sudo systemctl restart php8.3-fpm`.

Daily backups need one line in `sudo crontab -u www-data -e`:

```
* * * * * cd /var/www/cafe-pos && php artisan schedule:run >> /dev/null 2>&1
```

Backups stay on the same server for 30 days. **Download one regularly**; a backup on a lost server is lost too.

## Updating

```bash
cd /var/www/cafe-pos && sudo -u www-data php artisan backup:run
git pull && composer install --no-dev --optimize-autoloader && npm ci && npm run build
php artisan migrate --force && php artisan optimize && sudo systemctl reload php8.3-fpm
```

## Online orders

Customers use `https://your-domain/`; staff use `https://your-domain/staff`. Orders are off until you start them:

1. **Settings:** set the hours, the delivery charge per km and when delivery is free. At the cafe, press *Use this device's location* so distances can be measured (needs https). Replace the delivery areas with real place names and their distance.
2. **Orders:** press *Start taking orders*. Keep this app open on the till; it rings until someone answers.

## On each device

Open `https://your-domain/staff` in Chrome, sign in once with internet, then menu > *Add to Home screen* (Android) or *Install* (desktop).

**Printers:** install the printer in the device's own settings; the app prints through the normal print dialog. Bluetooth
receipt printers on Android usually need the maker's print service or an app such as RawBT, which then appears in that dialog.
