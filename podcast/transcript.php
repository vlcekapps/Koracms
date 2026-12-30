<?php
require_once __DIR__ . '/../db.php';
$isHeadRequest = requireReadOnlyHttpMethod();
checkMaintenanceMode();

if (!isModuleEnabled('podcast')) {
    sendReadOnlyNotFoundResponse('Přepis není dostupný.', $isHeadRequest);
}

$episodeId = inputInt('get', 'id');
if ($episodeId === null || $episodeId < 1) {
    sendReadOnlyNotFoundResponse('Přepis nebyl nalezen.', $isHeadRequest);
}

$pdo = db_connect();
$stmt = $pdo->prepare(
    "SELECT p.*, s.slug AS show_slug, s.title AS show_title, s.status AS show_status, s.is_published AS show_is_published,
            s.deleted_at AS show_deleted_at, s.updated_at AS show_updated_at
     FROM cms_podcasts p
     INNER JOIN cms_podcast_shows s ON s.id = p.show_id
     WHERE p.id = ? LIMIT 1"
);
$stmt->execute([$episodeId]);
$episode = $stmt->fetch() ?: null;
if ($episode === null || !podcastEpisodeIsPublic($episode) || normalizePlainText((string)($episode['transcript'] ?? '')) === '') {
    sendReadOnlyNotFoundResponse('Přepis nebyl nalezen.', $isHeadRequest);
}

$language = trim((string)getSetting('site_language', 'cs')) ?: 'cs';
$episodePath = podcastEpisodePublicPath($episode);
$updatedTimestamp = max(
    strtotime((string)($episode['updated_at'] ?? $episode['created_at'] ?? 'now')) ?: time(),
    strtotime((string)$episode['show_updated_at']) ?: 0
);
$renderedTranscript = renderContent((string)$episode['transcript']);
$etag = '"' . hash('sha256', serialize([KORA_VERSION, $episodePath, $language, $episode['title'], $episode['show_title'], $renderedTranscript])) . '"';
header('Cache-Control: public, no-cache, must-revalidate');
header('ETag: ' . $etag);
header('Last-Modified: ' . storedFileHttpDate($updatedTimestamp));
if (storedFileRequestValidatorsMatch($etag, null)) {
    http_response_code(304);
    exit;
}
sendReadOnlyContentHeaders('text/html; charset=UTF-8', $isHeadRequest, '', 'noindex, follow');

?>
<!doctype html>
<html lang="<?= h($language) ?>">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <title>Přepis: <?= h((string)$episode['title']) ?></title>
<?= standaloneStylesheetTag() ?>
</head>
<body class="standalone-page standalone-page--transcript">
  <a href="#obsah" class="skip-link">Přeskočit na obsah</a>
  <main id="obsah" tabindex="-1" aria-labelledby="podcast-transcript-heading">
    <h1 id="podcast-transcript-heading">Přepis: <?= h((string)$episode['title']) ?></h1>
    <p><?= h((string)$episode['show_title']) ?></p>
    <p><a href="<?= h($episodePath) ?>">Přejít na epizodu <?= h((string)$episode['title']) ?></a></p>
    <div><?= $renderedTranscript ?></div>
  </main>
</body>
</html>
