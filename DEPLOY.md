# Deploying Cirvo (API + world server) on your own server

> **Free, no card:** use [DEPLOY-RENDER.md](DEPLOY-RENDER.md) (Render + Neon). This guide is for a server of your
> own: Oracle Cloud Always Free (needs a card that pays abroad), or any small VPS (Hetzner, Contabo,
> DigitalOcean…). It runs the full stack, including Redis and Reverb for realtime messages.

The website and app (frontend) run on **Vercel**. Everything else runs on **one Oracle Cloud "Always Free"
server** with Docker:

```
Browser ──HTTPS──► Vercel (cirvo-puce.vercel.app)       website + app
   │
   ├─HTTPS / WSS──► Caddy ─► cirvo-api.duckdns.org   ─► app (Laravel API)   ┐
   │                     │                          └► reverb (/app/*)       ├─ postgres, redis
   │                     └► cirvo-world.duckdns.org ─► world (Node)          ┘   queue, scheduler
   └─WSS──────────► LiveKit Cloud (audio / video)
```

| Container | What it runs |
|---|---|
| `caddy` | The only public ports (80, 443). Issues and renews HTTPS certificates by itself |
| `app` | Laravel API (FrankenPHP) |
| `queue` | `php artisan queue:work`: emails, SMS, reports, media removals |
| `scheduler` | `php artisan schedule:work`: generated sessions, scheduled reports |
| `reverb` | Realtime messages (WebSocket) |
| `world` | The virtual office world server (`Cirvo-World-Server` repo) |
| `postgres`, `redis` | Database and queue / cache |

Files: `Dockerfile`, `deploy/docker-compose.yml`, `deploy/Caddyfile`, `deploy/init-env.sh`,
`.env.production.example`.

Secrets (passwords, keys) are created **on the server** by `deploy/init-env.sh` and stay in its `.env`.
Never commit that file or paste it into a chat.

---

## 1. Create the server (Oracle Cloud)

1. Sign up: <https://signup.cloud.oracle.com/>. A card is asked for verification only; Always Free resources
   are never charged. Pick a **home region** close to your users (e.g. Germany Central (Frankfurt),
   UAE East (Dubai) or Saudi Arabia West (Jeddah)). It cannot be changed later.
2. Open <https://cloud.oracle.com/compute/instances> → **Create instance**.
   - **Name:** `cirvo`.
   - **Image and shape → Edit:**
     - Image: **Canonical Ubuntu 24.04**.
     - Shape: **Ampere → VM.Standard.A1.Flex**, **2 OCPUs, 12 GB memory** (inside the free allowance).
   - **Networking:** *Create new virtual cloud network* and *Create new public subnet*;
     **Assign a public IPv4 address: Yes**.
   - **Add SSH keys:** *Generate a key pair for me* → **Save private key** (a `.key` file). Keep it safe:
     it is the only way into the server.
   - **Create.** When the state is **Running**, copy the **Public IP address**.
   - *"Out of capacity for shape VM.Standard.A1.Flex"*: pick another *Availability domain* in Placement,
     or try again later (Oracle frees capacity during the day).
3. Open the web ports: on the instance page click the **Subnet** link → **Security** (or *Security Lists*)
   → **Default Security List** → **Add Ingress Rules**:

   | Source CIDR | IP Protocol | Destination port |
   |---|---|---|
   | `0.0.0.0/0` | TCP | `80,443` |
   | `0.0.0.0/0` | UDP | `443` |

## 2. Free domains (DuckDNS)

1. <https://www.duckdns.org> → sign in (e.g. with GitHub).
2. Add two sub domains, for example `cirvo-api` and `cirvo-world`.
3. In **current ip** of **each** one, put the server's public IP → **update ip**.
4. Check (on your PC): `nslookup cirvo-api.duckdns.org` must answer the server's IP.

The rest of this guide uses `cirvo-api.duckdns.org` and `cirvo-world.duckdns.org`; use your names if
they differ.

## 3. Connect to the server

On Windows (PowerShell), once, make the key private (SSH refuses keys others can read):

```powershell
icacls "C:\path\to\ssh-key.key" /inheritance:r /grant:r "$($env:USERNAME):R"
```

Then connect (the user on Oracle's Ubuntu image is `ubuntu`):

```powershell
ssh -i "C:\path\to\ssh-key.key" ubuntu@SERVER_IP
```

Every command below runs **on the server**, in this SSH window.

## 4. Prepare the server (once)

```bash
sudo apt update && sudo apt -y upgrade

# Oracle's Ubuntu image blocks every port but SSH in its own firewall: open 80 and 443.
sudo iptables -I INPUT 6 -m state --state NEW -p tcp --dport 80 -j ACCEPT
sudo iptables -I INPUT 6 -m state --state NEW -p tcp --dport 443 -j ACCEPT
sudo iptables -I INPUT 6 -m state --state NEW -p udp --dport 443 -j ACCEPT
sudo netfilter-persistent save

# Docker (official script) and permission to use it without sudo.
curl -fsSL https://get.docker.com | sudo sh
sudo usermod -aG docker ubuntu
exit
```

Connect again with the same `ssh` command (the new permission needs a new login), then check:
`docker run --rm hello-world`.

## 5. Get the code

```bash
mkdir -p ~/cirvo && cd ~/cirvo
git clone https://github.com/ElhamSamir151196/Cirvo-Backend.git
git clone https://github.com/ElhamSamir151196/Cirvo-World-Server.git
cd Cirvo-Backend
```

The two folders must sit side by side: the compose file builds the world server from
`../../Cirvo-World-Server`.

## 6. Production settings (.env)

```bash
sh deploy/init-env.sh cirvo-api.duckdns.org cirvo-world.duckdns.org https://cirvo-puce.vercel.app
nano .env
```

`init-env.sh` generates every secret (APP_KEY, database password, Reverb and world keys) and puts in the
domains. In `nano`, fill in only these lines:

| Line | Value |
|---|---|
| `MAIL_USERNAME`, `MAIL_FROM_ADDRESS` | Your Gmail address |
| `MAIL_PASSWORD` | A Gmail **App Password**: <https://myaccount.google.com/apppasswords> (needs 2-Step Verification). 16 letters, no spaces |
| `CONTACT_NOTIFY_EMAIL` | Inbox for Contact page messages |
| `ADMIN_PHONE_NUMBER`, `ADMIN_PASSWORD` | The platform super admin (`+20…`, a strong password) |
| `LIVEKIT_URL`, `LIVEKIT_API_KEY`, `LIVEKIT_API_SECRET` | <https://cloud.livekit.io> → your project → **Settings → API Keys** |

Save with **Ctrl+O**, **Enter**, then exit with **Ctrl+X**.

`OTP_TEST_MODE=true` is on: every password reset code is `1234` until an SMS provider is connected.
Turn it off (`false`) as soon as real SMS works, or limit it with `OTP_TEST_PHONES`.

## 7. Start everything

```bash
cd ~/cirvo/Cirvo-Backend/deploy
docker compose up -d --build                         # first build: about 10–20 minutes
docker compose ps                                    # every service "running" / "healthy"
docker compose exec app php artisan migrate --seed --force   # tables, roles, super admin
```

Check (from the server or your PC):

```bash
curl https://cirvo-api.duckdns.org/api/v1/health      # {"success":true,...}
curl https://cirvo-world.duckdns.org/health
```

The first HTTPS request can take a few seconds while Caddy gets the certificates.

## 8. Point the frontend at the API (Vercel)

1. Show the Reverb key on the server: `grep ^REVERB_APP_KEY ~/cirvo/Cirvo-Backend/.env`
   (it is a public key, safe to put in Vercel).
2. Vercel → project **cirvo** → **Settings → Environment Variables**, for **Production**:

   | Name | Value |
   |---|---|
   | `VITE_API_URL` | `https://cirvo-api.duckdns.org/api/v1` |
   | `VITE_REVERB_APP_KEY` | the key from step 1 |
   | `VITE_REVERB_HOST` | `cirvo-api.duckdns.org` |
   | `VITE_REVERB_PORT` | `443` |
   | `VITE_REVERB_SCHEME` | `https` |

3. **Deployments** → the latest one → **⋯ → Redeploy** (VITE values are read at build time).

The world server address needs nothing in Vercel: the API sends it with each world ticket (`WORLD_URL`).

## 9. Everyday commands (in `~/cirvo/Cirvo-Backend/deploy`)

| Task | Command |
|---|---|
| Update after a push | `git -C .. pull && git -C ../../Cirvo-World-Server pull && docker compose up -d --build && docker compose exec app php artisan migrate --force` |
| Logs (live) | `docker compose logs -f app queue world` (Ctrl+C to stop) |
| Restart one service | `docker compose restart world` |
| After editing `.env` | `docker compose up -d` (recreates the services with the new values) |
| Artisan / tinker | `docker compose exec app php artisan tinker` |
| Database backup | `docker compose exec -T postgres pg_dump -U cirvo cirvo \| gzip > ~/cirvo-$(date +%F).sql.gz` |
| Stop everything | `docker compose down` (data stays in Docker volumes; `down -v` would **delete** it) |

## Troubleshooting

| Symptom | Check |
|---|---|
| HTTPS / certificate errors | `docker compose logs caddy`. DuckDNS must point at the server IP, and ports 80/443 must be open in **both** the Oracle Security List (step 1.3) and the server firewall (step 4) |
| Browser: CORS error | `FRONTEND_URL` in `.env` must be exactly the Vercel URL (no trailing `/`); then `docker compose up -d` |
| Office: "can't connect" | `curl https://cirvo-world.duckdns.org/health`; `docker compose logs world` |
| Emails not arriving | `docker compose logs queue`; the Gmail App Password and 2-Step Verification |
| Oracle stopped the server | Always Free instances that stay almost idle for 7 days can be reclaimed. Start it again from the console; data on the boot volume stays |
