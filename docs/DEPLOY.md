# Putting Watan Cafe on a VPS

Uses Docker. Everything it creates is named `watan-cafe` and has its own database and network, so it can share a
server with other apps. It listens on one port that only the server itself can reach; the server's web server
passes the domain to it. **HTTPS is required**: browsers only allow offline selling, installing the app and sharing
a location on https.

## First time

```bash
git clone <this repository> /opt/watan-cafe && cd /opt/watan-cafe
./deploy/install.sh https://your-domain        # add a port at the end if 8095 is taken
docker compose exec -u www-data app php artisan app:admin owner --name="Your Name"   # asks for a password
```

This makes `.env` with random passwords. **Keep a copy of `.env` somewhere safe.**

Then point the domain's A record at the server and connect the web server:

- **nginx on the server:** copy `deploy/nginx-docker.conf` to `/etc/nginx/sites-available/watan-cafe`, change the name and
  port, link it into `sites-enabled`, run `sudo nginx -t && sudo systemctl reload nginx`, then `sudo certbot --nginx -d your-domain`.
- **Another web server or panel:** send the domain to `http://127.0.0.1:8095`, passing `Host`, `X-Forwarded-For` and
  `X-Forwarded-Proto`, and allow uploads of 512 MB.
- **A proxy that itself runs in Docker** cannot reach `127.0.0.1` of the server. Connect it to the app's network with
  `docker network connect watan-cafe_default <proxy container>` and send the domain to `http://watan-cafe-app-1:80`.

## Changing the domain later

Change `APP_URL` in `.env`, run `docker compose up -d --wait`, then change the name in the web server and get a certificate for it.

## Updating

```bash
cd /opt/watan-cafe && git pull && ./deploy/install.sh     # backs up first, keeps all data
```

## Looking after it

- Logs: `docker compose logs --tail 100 app`. Stop: `docker compose stop`. Start: `docker compose up -d`.
- **Never run `docker compose down -v`**: `-v` erases the database, the pictures and the backups.
- A backup is made every day at 5:30 am and kept 30 days, on the same server. **Download one regularly** from the
  Backups page; a backup on a lost server is lost too.

## Online orders

Customers use `https://your-domain/`; staff use `https://your-domain/staff`. Orders are off until you start them:

1. **Settings:** set the hours, the delivery charge per km and when delivery is free. At the cafe, press *Use this device's location* so distances can be measured (needs https). Replace the delivery areas with real place names and their distance.
   Customers are asked for their location at checkout, and their village is looked up on OpenStreetMap's free service
   ([its rules](https://operations.osmfoundation.org/policies/nominatim/): one lookup a second for the whole site, credit shown on the page). Settings has a switch to stop using it.
2. **Orders:** press *Start taking orders*. Keep this app open on the till; it rings until someone answers.

## WhatsApp and order emails

- **WhatsApp:** enter the cafe's mobile number in **Settings**. Customers then see *Send on WhatsApp* after ordering. It is a plain link, so it needs no account.
- **Emails:** the `scheduler` container sends each new online order through [Brevo](https://www.brevo.com/) within about a minute. It is apart from
  ordering, so a Brevo fault never stops an order; it retries for two hours and Settings shows the reason.
  1. In Brevo, open **Settings > Senders, Domains, IPs > Domains**, add the domain and put the DNS records it shows (Brevo code, DKIM) at the domain's DNS provider.
     A domain whose DMARC policy is `reject` loses every email until DKIM is authenticated.
  2. Create an API key, and enter it in the app's **Settings** as an admin, with the address that gets the emails. Save, then press *Send a test email*.
  3. If Brevo blocks unknown IP addresses, allow the server's address in **Settings > Security > Authorized IPs**.

## On each device

Open `https://your-domain/staff` in Chrome, sign in once with internet, then menu > *Add to Home screen* (Android) or *Install* (desktop).

**Printers:** install the printer in the device's own settings; the app prints through the normal print dialog. Bluetooth
receipt printers on Android usually need the maker's print service or an app such as RawBT, which then appears in that dialog.
