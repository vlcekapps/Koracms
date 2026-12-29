<!DOCTYPE html>
<html lang="cs">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <meta name="robots" content="noindex, nofollow, noarchive">
  <title>404: <?= h($title) ?> – <?= h($siteName) ?></title>
  <link rel="stylesheet" href="<?= h(themeAssetUrl('assets/public-core.css', defaultThemeName())) ?>">
  <link rel="stylesheet" href="<?= h(themeAssetUrl('assets/public.css', $themeName)) ?>">
<?= themeCssVariablesStyleTag($themeName) ?>
</head>
<body class="<?= h($bodyClassAttr ?? 'theme-public page-not-found') ?>">
<a href="#obsah" class="skip-link">Přeskočit na obsah</a>
<div class="site-shell">
  <?= renderThemePartial('header', [
      'siteName' => $siteName,
      'siteDescription' => '',
      'showSiteDescription' => false,
      'currentNav' => '',
      'pageKind' => 'utility',
  ], $themeName) ?>
  <main id="obsah" class="site-main" tabindex="-1">
    <div class="container">
      <?= $content ?>
    </div>
  </main>
</div>
</body>
</html>
