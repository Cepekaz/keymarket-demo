# Deploying keymarket

The live demo uses three free services:

| Part | Service | Configured in |
|---|---|---|
| Database | Neon, project `eneba-marketplace`, branch `production` (PostgreSQL 18, Frankfurt) | the Neon Console |
| API (Symfony, PHP 8.4) | Render, Docker web service `keymarket-api` (Frankfurt) | [`render.yaml`](../render.yaml), [`backend/Dockerfile`](../backend/Dockerfile) |
| Website (React) | Vercel, project `keymarket-demo` | [`frontend/vercel.json`](../frontend/vercel.json) |

The browser loads the website from Vercel. The website calls the API on Render at
`/graphql`, and the API reads and writes the Neon database.

## 1. Put the code on GitHub

1. Create an empty GitHub repository named `keymarket-demo` (no README, no .gitignore).
2. From the project folder:

   ```
   git remote add origin https://github.com/<your-user>/keymarket-demo.git
   git push -u origin main
   ```

## 2. API on Render

1. Sign up at [render.com](https://render.com) with your GitHub account.
2. Click **New > Blueprint** and pick the `keymarket-demo` repository. Render reads `render.yaml`.
3. Render asks for `DATABASE_URL`. Paste the Neon connection string for the production database:
   Neon Console > project `eneba-marketplace` > **Connect** > branch `production`,
   database `neondb` > turn **Connection pooling** off > copy.
   The host name must not contain `-pooler`.
   This value lives only in Render: never put it in a file in git.
4. Click **Deploy**. The first build can take several minutes because PHP extensions are compiled.
   On its first start, the container creates the tables and loads the demo data
   ([`backend/docker/start.sh`](../backend/docker/start.sh)). Later starts change nothing.
5. Check `https://keymarket-api.onrender.com/health`. It should show `{"status":"ok","database":"ok"}`.
   If Render gave the service another address because the name was taken, use that address below.

Render generates `APP_SECRET` and `JWT_SECRET` itself. `CORS_ALLOW_ORIGIN` lets only the Vercel site
(and its preview deployments) call the API from a browser.

## 3. Website on Vercel

1. Sign up at [vercel.com](https://vercel.com) with your GitHub account.
2. Click **Add New > Project** and import the `keymarket-demo` repository.
3. Set **Root Directory** to `frontend`. Vercel detects Vite by itself.
4. Add the environment variable `VITE_API_URL` = `https://keymarket-api.onrender.com/graphql`.
5. Click **Deploy**. The site appears at `https://keymarket-demo.vercel.app`.

## 4. If an address is different

- **The Vercel address does not start with `keymarket-demo`.** In Render, open `keymarket-api` > **Environment** and set
  `CORS_ALLOW_ORIGIN` to `^https://<your-project>[a-z0-9-]*\.vercel\.app$`. Saving redeploys the API.
- **The Render address is different.** In Vercel, open **Settings > Environment Variables**, change `VITE_API_URL`
  and redeploy. Vite writes the address into the built website, so a new build is needed.

## How the live demo behaves

- The free Render service sleeps after 15 minutes without visitors. The next visit wakes it in about a minute,
  and the website shows a notice while it waits.
- Every push to `main` redeploys automatically: Render only when something in `backend/` changed, Vercel for the website.
- Demo login: `demo@eneba.test` / `demo1234`. Payments are simulated and all keys are fake.
