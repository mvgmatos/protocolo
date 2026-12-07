<?php
/**
 * Helper de Ícones Lucide para PHP
 */

function icon(string $name, int $size = 20, string $class = ''): string {
    if ($name === 'more-horizontal' || $name === 'ellipsis') {
        return sprintf(
            '<svg class="%s inline-block shrink-0" style="width:%dpx;height:%dpx;" viewBox="0 0 24 24" fill="currentColor"><circle cx="5" cy="12" r="2.2"/><circle cx="12" cy="12" r="2.2"/><circle cx="19" cy="12" r="2.2"/></svg>',
            htmlspecialchars($class, ENT_QUOTES),
            $size,
            $size
        );
    }
    if ($name === 'currency-real' || $name === 'real' || $name === 'brazilian-real' || $name === 'moeda-real') {
        return sprintf(
            '<svg class="%s inline-block shrink-0" style="width:%dpx;height:%dpx;" viewBox="0 0 24 24" fill="none"><circle cx="12" cy="12" r="9.5" stroke="currentColor" stroke-width="2"/><text x="12" y="15.2" font-size="9" font-weight="900" font-family="system-ui, -apple-system, sans-serif" text-anchor="middle" fill="currentColor">R$</text></svg>',
            htmlspecialchars($class, ENT_QUOTES),
            $size,
            $size
        );
    }
    return sprintf(
        '<i data-lucide="%s" class="%s inline-block shrink-0" style="width:%dpx;height:%dpx;stroke-width:2;"></i>',
        htmlspecialchars($name, ENT_QUOTES),
        htmlspecialchars($class, ENT_QUOTES),
        $size,
        $size
    );
}
