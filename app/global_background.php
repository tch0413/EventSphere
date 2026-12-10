<?php
declare(strict_types=1);

function globalBackgroundRouteEnabled(string $page): bool {
 return !in_array($page,['support','policy','staffhelp','account','notifications','mfa','forgot','reset'],true);
}

function renderGlobalBackground(): void {
 echo '<div class="es-global-background" aria-hidden="true">'
  .'<img class="es-global-background-photo" src="assets/venues/sipadan-i-iii.webp" alt="" decoding="async" fetchpriority="low">'
  .'<svg class="es-global-background-ribbons" viewBox="0 0 1600 900" preserveAspectRatio="none" xmlns="http://www.w3.org/2000/svg" focusable="false">'
  .'<path d="M-80 790C220 690 350 820 620 690S1050 540 1680 650"/>'
  .'<path d="M-90 840C210 740 390 875 670 745S1100 600 1690 710"/>'
  .'<path d="M-70 885C260 790 425 925 720 800S1160 660 1700 765"/>'
  .'<path class="es-global-background-ribbon-secondary" d="M-100 735C210 635 335 765 575 640S1010 485 1670 605"/>'
  .'</svg></div>';
}
