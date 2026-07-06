<?php

/**
 * Render Breadcrumbs secara dinamis
 * @param array $items Array asosiatif ['Label' => 'URL' atau null untuk active]
 * @return string HTML Breadcrumb
 */
function renderBreadcrumb($items = []) {
    $html = '<nav aria-label="breadcrumb" class="breadcrumb-container-premium">';
    $html .= '<ol class="breadcrumb-modular">';
    
    // Default Home / Dashboard icon
    $html .= '<li class="breadcrumb-item-modular">';
    $html .= '<a href=BASE_URL . "/modules/admin/index.php" title="Beranda Dashboard"><i class="bi bi-house-door-fill"></i></a>';
    $html .= '</li>';

    foreach ($items as $label => $url) {
        if ($url) {
            $html .= '<li class="breadcrumb-item-modular">';
            $html .= '<a href="' . $url . '">' . htmlspecialchars($label) . '</a>';
            $html .= '</li>';
        } else {
            $html .= '<li class="breadcrumb-item-modular active" aria-current="page">';
            $html .= '<span>' . htmlspecialchars($label) . '</span>';
            $html .= '</li>';
        }
    }

    $html .= '</ol></nav>';
    return $html;
}

