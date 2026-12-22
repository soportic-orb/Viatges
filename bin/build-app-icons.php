<?php

declare(strict_types=1);

/**
 * Genera les icones de la webapp instal·lable (public/assets/app/): brúixola de Tabler Icons (MIT) en
 * blanc sobre el blau dels botons (#0078AD). Les PNG es versionen; aquest script només cal tornar-lo a
 * executar si canvia el disseny. Les PNG es dibuixen amb Chromium (Node + Playwright) a la màquina de
 * desenvolupament; en producció no cal res.
 *
 * Ús: php bin/build-app-icons.php
 */

$out = dirname(__DIR__) . '/public/assets/app';
$compass = '<path d="M8 16l2 -6l6 -2l-2 6l-6 2"/><path d="M3 12a9 9 0 1 0 18 0a9 9 0 1 0 -18 0"/>'
    . '<path d="M12 3l0 2"/><path d="M12 19l0 2"/><path d="M3 12l2 0"/><path d="M19 12l2 0"/>';

/**
 * @param float $inset Proporció de marge al voltant de la brúixola (les maskable necessiten zona segura)
 * @param int $radius Radi de les cantonades sobre 512 (0: quadrat, el sistema ja la retalla)
 */
$svg = static function (float $inset, int $radius) use ($compass): string {
    $size = 512 * (1 - 2 * $inset);
    $scale = $size / 24;
    $offset = 512 * $inset;
    return '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 512 512">'
        . sprintf('<rect width="512" height="512" rx="%d" fill="#0078AD"/>', $radius)
        . sprintf('<g transform="translate(%.2f %.2f) scale(%.4f)" fill="none" stroke="#FFFFFF" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round">%s</g>', $offset, $offset, $scale, $compass)
        . '</svg>';
};

$files = [
    'icon.svg' => [$svg(0.16, 112), null],
    'icon-192.png' => [$svg(0.16, 0), 192],
    'icon-512.png' => [$svg(0.16, 0), 512],
    // Zona segura de les maskable: el 80 % central.
    'icon-maskable-512.png' => [$svg(0.24, 0), 512],
    'apple-touch-icon.png' => [$svg(0.18, 0), 180],
    'favicon-32.png' => [$svg(0.1, 112), 32],
];
$jobs = [];
foreach ($files as $name => [$content, $px]) {
    if ($px === null) {
        file_put_contents("{$out}/{$name}", $content . "\n");
    } else {
        $jobs[] = ['svg' => $content, 'px' => $px, 'file' => "{$out}/{$name}"];
    }
}
$script = <<<'JS'
const { chromium } = require('playwright');
(async () => {
  const jobs = JSON.parse(require('fs').readFileSync(0, 'utf8'));
  const browser = await chromium.launch();
  for (const job of jobs) {
    const page = await browser.newPage({ viewport: { width: job.px, height: job.px }, deviceScaleFactor: 1 });
    await page.setContent(`<style>html,body{margin:0;background:transparent}svg{display:block;width:${job.px}px;height:${job.px}px}</style>${job.svg}`);
    await page.screenshot({ path: job.file, omitBackground: true });
    await page.close();
  }
  await browser.close();
})().catch((e) => { console.error(e); process.exit(1); });
JS;
$proc = proc_open(['node', '-e', $script], [0 => ['pipe', 'r'], 1 => STDOUT, 2 => STDERR], $pipes);
if (!is_resource($proc)) {
    fwrite(STDERR, "Cal Node amb Playwright per dibuixar les PNG.\n");
    exit(1);
}
fwrite($pipes[0], (string) json_encode($jobs));
fclose($pipes[0]);
if (proc_close($proc) !== 0) {
    exit(1);
}
echo 'Icones de l\'app generades a public/assets/app/' . PHP_EOL;
