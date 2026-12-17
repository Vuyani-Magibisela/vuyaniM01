# Portfolio homepage

The main app serves the homepage at [localhost:8090](http://localhost:8090/). Its PHP view is `portfolio-website/app/views/home/index.php`. The existing HomeController supplies the three most recent published articles on each request. The newest also appears below the hero buttons. Internal links and local images use the app's configured base URL.

The four selected project previews are curated in `homepage/src/projects.js`. The Projects page and its admin controls still use the database. Artwork lives in `portfolio-website/public/images/studio/`. The Python and footwear cards use illustrations. Blog and project uploads stay in the application's existing upload folders and are excluded from Git.

## Local development

From the repository root, start the existing Docker stack using the instructions in DOCKER.md. Node is only needed to rebuild or test the frontend. The browser loads local, compiled files from `portfolio-website/public/studio/`. That directory belongs to Vite and is replaced during each build.

```powershell
npm.cmd --prefix homepage ci
npm.cmd --prefix homepage run build
npm.cmd --prefix homepage run check
docker compose exec -T app php tools/check-home.php
docker compose exec -T -e APP_BASE_URL=/public app php tools/check-home.php
```

The Chrome checks use the local Docker app, block third-party requests and form submissions, and save screenshots under `tmp/homepage/`. The PHP checks render sample posts in memory. Neither check sends email or signs in to the admin dashboard.

## Editing

- Edit the layout in the PHP view and theme colours in `portfolio-website/public/css/themes/home.css`. Both changes apply directly.
- Edit animation, styles and model code in `homepage/src/`, then rebuild. Keep the compiled files with the PHP project. There is no dependency on the standalone preview or a separate dev server.
- The public theme initializer in `portfolio-website/public/js/public-theme.js` reads the existing theme choice. System follows device changes. Light and Dark overrides persist across public pages.
- To use a Blender export, put the GLB in `portfolio-website/public/studio-models/` and set `modelFile` in `src/scene.js`. For Draco compression copy the matching decoder files from `homepage/node_modules/three/examples/jsm/libs/draco/gltf/` into `public/studio-models/draco/`. Optional named parts Front, Back, Left and Right support the exploded view. Replace the poster and accessible description to match the new model.
