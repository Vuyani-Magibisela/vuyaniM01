<?php
require_once dirname(__DIR__, 2) . '/config/config.php';

$escape = static fn(string $value): string => htmlspecialchars($value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
$baseUrl = $escape(rtrim(BASE_URL, '/'));
$images = $baseUrl . '/images/studio';
$public = dirname(__DIR__, 3) . '/public';
$studio = $public . '/studio';
$articleUrl = static fn(array $post): string => $baseUrl . '/blog/article/' . rawurlencode($post['slug']);
$latest = $latestPosts[0] ?? null;
?>
<!doctype html>
<html lang="en">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <meta name="theme-color" content="#090a0f">
  <script src="<?= $baseUrl ?>/js/public-theme.js"></script>
  <title>Vuyani Magibisela — ICT Innovator, Full-Stack Developer &amp; 3D/STEM Mentor</title>
  <meta name="description" content="Vuyani Magibisela, Johannesburg-based ICT trainer, full-stack developer and STEM mentor. Explore learning platforms, robotics, Python tools and Blender concepts.">
  <link rel="icon" href="<?= $images ?>/vm.svg" type="image/svg+xml">
  <link rel="apple-touch-icon" href="<?= $baseUrl ?>/images/favicon/apple-touch-icon.png">
  <link rel="stylesheet" href="<?= $baseUrl ?>/studio/home.css?v=<?= filemtime($studio . '/home.css') ?>">
  <link rel="stylesheet" href="<?= $baseUrl ?>/css/themes/home.css?v=<?= filemtime($public . '/css/themes/home.css') ?>">
  <script type="module" src="<?= $baseUrl ?>/studio/home.js?v=<?= filemtime($studio . '/home.js') ?>"></script>
  <?php require dirname(__DIR__) . '/partials/tracking.php'; ?>
</head>
<body>
  <svg class="symbols" xmlns="http://www.w3.org/2000/svg" aria-hidden="true">
    <symbol id="logo" viewBox="0 0 73 32"><path fill="currentColor" d="M0 2h9l6 17L26 2h9L17 30h-6zm22 28L40 2h7l3 15L61 2h8l-5 28h-8l2.5-14L48 30h-3l-3.5-15-10 15z"/><path fill="#ff792f" d="M67 24h6v6h-6z"/></symbol>
    <symbol id="arrow" viewBox="0 0 24 24"><path d="M5 19 19 5M5.5 5H19v13.5"/></symbol>
    <symbol id="down" viewBox="0 0 24 24"><path d="M12 3v18m-8-8 8 8 8-8"/></symbol>
    <symbol id="rotate" viewBox="0 0 28 24"><path d="M16 18c6-.4 11-2.5 11-6S21 6 14 6 1 8 1 12c0 2.7 3.7 5 9 5.8m-4-4.5 4.5 4.5L6 22"/><path d="M14 2v20" stroke-dasharray="2 3"/></symbol>
    <symbol id="layers" viewBox="0 0 24 24"><path d="m2 7 10-5 10 5-10 5zM2 12l10 5 10-5M2 17l10 5 10-5"/></symbol>
    <symbol id="reset" viewBox="0 0 24 24"><path d="M3 4v6h6m-6 0a9 9 0 1 1 1.8 8"/></symbol>
    <symbol id="close" viewBox="0 0 24 24"><path d="m5 5 14 14M19 5 5 19"/></symbol>
  </svg>
  <a class="skip" href="#work">Skip to work</a>
  <div id="loader" hidden aria-hidden="true"><svg class="logo" viewBox="0 0 73 32"><use href="#logo"/></svg><progress max="100"></progress><span></span></div>
  <header>
    <div class="wrap bar">
      <a class="brand" href="#home" aria-label="Vuyani Magibisela home"><svg class="logo" viewBox="0 0 73 32" aria-hidden="true"><use href="#logo"/></svg></a>
      <nav id="nav" aria-label="Main" data-lenis-prevent>
        <div class="explore">
          <button id="explore" aria-expanded="false" aria-controls="sections">Explore <svg viewBox="0 0 16 16" aria-hidden="true"><path d="m4 6 4 4 4-4"/></svg></button>
          <div id="sections">
            <small>On this page</small>
            <a href="#home">Home</a>
            <a href="#work">Selected work</a>
            <a href="#articles">Latest articles</a>
            <a href="#stem">STEM &amp; 3D</a>
            <a href="#platforms">Platforms</a>
            <a href="#contact">Get in touch</a>
            <div class="extra-pages">
              <a href="<?= $baseUrl ?>/blog/resources">Resources <svg><use href="#arrow"/></svg></a>
              <a href="<?= $baseUrl ?>/auth">Login <svg><use href="#arrow"/></svg></a>
            </div>
          </div>
        </div>
        <div class="site-pages">
          <small>Full site</small>
          <a href="<?= $baseUrl ?>/projects">Projects</a>
          <a href="<?= $baseUrl ?>/blog">Blog</a>
          <a href="<?= $baseUrl ?>/clients">Clients</a>
          <a href="<?= $baseUrl ?>/contact">Contact</a>
          <a class="mobile-extra" href="<?= $baseUrl ?>/blog/resources">Resources</a>
          <a class="mobile-extra" href="<?= $baseUrl ?>/auth">Login</a>
        </div>
      </nav>
      <label class="theme-picker">
        <svg class="mode-icon" viewBox="0 0 24 24" aria-hidden="true">
          <g id="system-icon"><rect x="2" y="4" width="20" height="14" rx="2"/><path d="M12 18v3m-4 0h8"/></g>
          <g id="light-icon"><circle cx="12" cy="12" r="4"/><path d="M12 2v2m0 16v2M2 12h2m16 0h2M5 5l1.4 1.4M17.6 17.6 19 19M5 19l1.4-1.4M17.6 6.4 19 5"/></g>
          <path id="dark-icon" d="M20.8 14A9 9 0 0 1 10 3.2 9 9 0 1 0 20.8 14Z"/>
        </svg>
        <select id="theme" aria-label="Colour theme" autocomplete="off">
          <option value="system">System</option>
          <option value="light">Light</option>
          <option value="dark">Dark</option>
        </select>
        <svg class="chevron" viewBox="0 0 16 16" aria-hidden="true"><path d="m4 6 4 4 4-4"/></svg>
      </label>
      <button id="sound" aria-pressed="false" aria-label="Sound"><span class="wave" aria-hidden="true"><i></i><i></i><i></i><i></i><i></i></span><span class="sound-label">Sound <span>off</span></span></button>
      <button id="menu" aria-controls="nav" aria-expanded="false" aria-label="Toggle navigation"><i></i><i></i></button>
    </div>
  </header>
  <main>
    <section class="hero" id="home" aria-labelledby="name">
      <div class="wrap landing">
        <div class="intro">
          <div class="kicker"><span></span> Hello, I’m</div>
          <h1 id="name"><span><b>Vuyani</b></span> <span><b>Magibisela<em>.</em></b></span></h1>
          <p>ICT Innovator, Full-Stack Developer<br>&amp; 3D/STEM Mentor</p>
          <div class="actions">
            <a class="btn primary" href="#work">Explore work <svg><use href="#down"/></svg></a>
            <a class="btn" href="#contact">Get in touch <svg><use href="#arrow"/></svg></a>
          </div>
          <?php if ($latest): ?>
            <a class="latest" href="<?= $articleUrl($latest) ?>">
              <small>Latest</small>
              <span><?= $escape(explode(' — ', $latest['title'], 2)[0]) ?></span>
              <svg aria-hidden="true"><use href="#arrow"/></svg>
            </a>
          <?php endif; ?>
        </div>
        <div class="visual">
          <div class="orbit" aria-hidden="true">
            <svg viewBox="0 0 600 600">
              <circle cx="300" cy="300" r="246"/>
              <circle cx="300" cy="300" r="270" stroke-dasharray="2 9"/>
              <circle cx="300" cy="300" r="244" stroke-dasharray="1 7" pathLength="1232" stroke-width="6"/>
              <path d="M82 187a246 246 0 0 1 67-81M481 467a246 246 0 0 1-77 56" class="arc"/>
              <path d="M57 300h-44m574 0h-44M300 13v44m0 486v44M82 82l23 23m390 390 23 23"/>
              <g class="cross"><path d="M76 500h16m-8-8v16M504 97h16m-8-8v16M88 126h12m-6-6v12M530 433h12m-6-6v12"/></g>
            </svg>
          </div>
          <div id="stage" data-models="<?= $baseUrl ?>/studio-models/" role="img" tabindex="0" aria-label="VM-01, an interactive floating robot. Drag or use arrow keys to rotate. Double click to reset.">
            <img class="poster" src="<?= $images ?>/vm-01.webp" alt="Floating orange and ivory robot with a smiling cyan display">
          </div>
          <div class="tag" aria-hidden="true"><i></i>VM-01</div>
        </div>
        <div class="rail">
          <a href="#work" class="scroll"><span class="mouse"></span>Scroll to explore</a>
          <div class="controls" hidden>
            <span><svg><use href="#rotate"/></svg>Drag to rotate</span>
            <button id="explode" class="circle" title="Exploded view" aria-label="Exploded view" aria-pressed="false"><svg><use href="#layers"/></svg></button>
            <button id="resetView" class="circle" title="Reset view" aria-label="Reset view"><svg><use href="#reset"/></svg></button>
          </div>
        </div>
      </div>
    </section>
    <section id="work" class="wrap block" aria-labelledby="workTitle">
      <div class="kicker"><span></span>01 / Portfolio</div>
      <div class="section-heading">
        <h2 id="workTitle">Selected work<em>.</em></h2>
        <a class="more" href="<?= $baseUrl ?>/projects">All projects <svg><use href="#arrow"/></svg></a>
      </div>
      <div class="projects" data-images="<?= $images ?>"></div>
    </section>
    <section class="wrap block" id="articles" aria-labelledby="articleTitle">
      <div class="kicker"><span></span>02 / Blog</div>
      <div class="section-heading">
        <h2 id="articleTitle">Latest articles<em>.</em></h2>
        <a class="more" href="<?= $baseUrl ?>/blog">View all articles <svg><use href="#arrow"/></svg></a>
      </div>
      <div class="stories">
        <?php foreach ($latestPosts as $post): ?>
          <?php
            $published = strtotime($post['published_at'] ?? '');
            $cover = !empty($post['featured_image'])
                ? $escape(\App\Core\publicImageUrl($post['featured_image']))
                : $images . '/vm.svg';
          ?>
          <article>
            <a class="story" href="<?= $articleUrl($post) ?>">
              <div class="cover">
                <img src="<?= $cover ?>" width="900" height="560" loading="lazy" decoding="async" alt="">
              </div>
              <div class="story-text">
                <?php if ($published !== false): ?>
                  <time datetime="<?= date('Y-m-d', $published) ?>"><?= date('j M Y', $published) ?></time>
                <?php endif; ?>
                <h3><?= $escape($post['title']) ?></h3>
                <span>Read article <svg aria-hidden="true"><use href="#arrow"/></svg></span>
              </div>
            </a>
          </article>
        <?php endforeach; ?>
        <?php if (!$latest): ?>
          <p>There are no published articles yet.</p>
        <?php endif; ?>
      </div>
    </section>
    <section id="stem" aria-labelledby="stemTitle">
      <div class="wrap studio">
        <div id="bench" aria-hidden="true"><img class="poster" src="<?= $images ?>/vm-01.webp" loading="lazy" alt=""></div>
        <div class="skills">
          <div class="kicker"><span></span>03 / STEM &amp; 3D</div>
          <h2 id="stemTitle">Disciplines<em>.</em></h2>
          <article>
            <h3>Web &amp; systems architecture</h3>
            <p>I build learning platforms from the network up, connecting ICT infrastructure to the tools learners and trainers use every day.</p>
            <small>PHP / MySQL / Django / JavaScript</small>
          </article>
          <article>
            <h3>Robotics &amp; physical computing</h3>
            <p>I mentor young makers as they turn a sensor reading into a decision, then test it on a robot they built themselves.</p>
            <small>Arduino / Raspberry Pi / LEGO SPIKE</small>
          </article>
          <article>
            <h3>Blender &amp; curriculum design</h3>
            <p>I turn modelling, lighting and rendering techniques into hands-on lessons, from a first mesh to a finished product visual.</p>
            <small>Blender / 3D printing / Prototyping</small>
          </article>
        </div>
      </div>
    </section>
    <section class="wrap block" id="platforms" aria-labelledby="impactTitle">
      <div class="kicker"><span></span>04 / Platforms &amp; impact</div>
      <div class="section-heading">
        <h2 id="impactTitle">Beyond the build<em>.</em></h2>
        <a class="more" href="<?= $baseUrl ?>/clients">View clients <svg><use href="#arrow"/></svg></a>
      </div>
      <div class="stats">
        <div><strong>100</strong><em>+</em><p>Students mentored</p></div>
        <div><strong>44</strong><p>AI lessons across 6 modules</p></div>
        <div><strong>2</strong><p>Featured learning platforms</p></div>
      </div>
      <div class="timeline">
        <article><small>Mentorship</small><div><h3>Clubhouse coordination</h3><p>Teaching digital skills, building curricula and guiding youth robotics teams through competition preparation at Sci-Bono.</p></div></article>
        <a href="https://github.com/Vuyani-Magibisela/Sci-Bono_Clubhoue_LMS" target="_blank" rel="noopener"><small>2025 / GitHub</small><div><h3>Clubhouse LMS</h3><p>A dedicated space for managing Clubhouse learning and member participation.</p></div><svg><use href="#arrow"/></svg></a>
        <a href="https://sci-bono-ai-hub.co.za/" target="_blank" rel="noopener"><small>2026 / Platform</small><div><h3>Sci-Bono AI Learning Hub</h3><p>Structured online learning for building practical AI literacy.</p></div><svg><use href="#arrow"/></svg></a>
      </div>
    </section>
  </main>
  <footer id="contact">
    <div class="wrap">
      <div class="kicker"><span></span>05 / Contact</div>
      <h2>Let’s talk<em>.</em></h2>
      <div class="actions">
        <a class="btn primary" href="<?= $baseUrl ?>/contact">Start an inquiry <svg><use href="#arrow"/></svg></a>
        <button id="copy" class="btn" title="Copy email address"><span aria-live="polite">admin@vuyanimagibisela.co.za</span><svg viewBox="0 0 24 24"><rect x="8" y="8" width="13" height="13" rx="2"/><path d="M4 16H3V3h13v1"/></svg></button>
      </div>
      <div class="site-map" role="navigation" aria-label="Site pages">
        <a href="#home">Home</a>
        <a href="<?= $baseUrl ?>/projects">Projects</a>
        <a href="<?= $baseUrl ?>/blog">Blog</a>
        <a href="<?= $baseUrl ?>/clients">Clients</a>
        <a href="<?= $baseUrl ?>/contact">Contact</a>
        <a href="<?= $baseUrl ?>/blog/resources">Resources</a>
        <a href="<?= $baseUrl ?>/auth">Login</a>
      </div>
      <div class="end">
        <span>© <?= date('Y') ?> Vuyani Magibisela · Johannesburg, ZA</span>
        <a href="https://github.com/Vuyani-Magibisela">GitHub <svg><use href="#arrow"/></svg></a>
        <a href="https://za.linkedin.com/in/vuyani-magibisela-a9b300109">LinkedIn <svg><use href="#arrow"/></svg></a>
        <a href="#home" class="circle" aria-label="Back to top"><svg><use href="#down"/></svg></a>
      </div>
    </div>
  </footer>
  <dialog id="projectPreview" aria-labelledby="projectTitle" data-lenis-prevent>
    <button class="circle close" aria-label="Close project"><svg><use href="#close"/></svg></button>
    <div class="detail"></div>
  </dialog>
</body>
</html>
