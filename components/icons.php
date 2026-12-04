<?php
// Line icons, drawn by us. Always next to a word, or on something with its own label.

const ICONS = [
    'book' => '<path d="M5 4h11a3 3 0 0 1 3 3v13H8a3 3 0 0 1-3-3zM5 17a3 3 0 0 1 3-3h11"/>',
    'home' => '<rect x="4" y="4" width="7" height="7" rx="1.5"/><rect x="13" y="4" width="7" height="7" rx="1.5"/><rect x="4" y="13" width="7" height="7" rx="1.5"/><rect x="13" y="13" width="7" height="7" rx="1.5"/>',
    'card' => '<rect x="3" y="6" width="18" height="13" rx="2"/><path d="M3 11h18M7 15h4"/>',
    'find' => '<circle cx="11" cy="11" r="6.5"/><path d="M16 16l4.500 4.500"/>',
    'clock' => '<circle cx="12" cy="12" r="8.5"/><path d="M12 7v5l3.500 2"/>',
    'scan' => '<path d="M4 8V5h3M17 5h3v3M20 16v3h-3M7 19H4v-3M8 9v6M11 9v6M13.500 9v6M16 9v6"/>',
    'cart' => '<path d="M3 5h3l2 10h10l2-7H7"/><circle cx="9" cy="19" r="1.4"/><circle cx="17" cy="19" r="1.4"/>',
    'back' => '<path d="M9 6L4 11l5 5M4 11h10a6 6 0 0 1 6 6v2"/>',
    'check' => '<circle cx="12" cy="12" r="8.5"/><path d="M8 12.500l2.700 2.700L16 9.500"/>',
    'alert' => '<path d="M12 4l9 16H3zM12 10v4M12 17v.2"/>',
    'money' => '<rect x="3" y="6" width="18" height="12" rx="2"/><circle cx="12" cy="12" r="2.6"/>',
    'chart' => '<path d="M4 20h16M7 16v-5M12 16V6M17 16v-8"/>',
    'tag' => '<path d="M4 4h8l8 8-8 8-8-8zM8.500 8.500v.1"/>',
    'users' => '<circle cx="9" cy="8" r="3.5"/><path d="M3 20c0-4 2.500-6 6-6s6 2 6 6M16 5a3.500 3.500 0 0 1 0 6.500M17.500 14.500c2.200.6 3.500 2.500 3.500 5.500"/>',
    'gear' => '<path d="M4 7h9M17 7h3M4 12h3M11 12h9M4 17h9M17 17h3"/><circle cx="15" cy="7" r="2"/><circle cx="9" cy="12" r="2"/><circle cx="15" cy="17" r="2"/>',
    'log' => '<path d="M6 3h9l4 4v14H6zM9 11h6M9 15h6"/>',
    'go' => '<path d="M9 6l6 6-6 6"/>',
    'fold' => '<rect x="4" y="5" width="16" height="14" rx="2"/><path d="M10 5v14M16 10l-2 2 2 2"/>',
    'shelf' => '<path d="M4 4v16M20 4v16M4 11h16M4 19h16M8 11V6M12 11V7M8 19v-5M12 19v-4M16 19v-5"/>',
    'pen' => '<path d="M4 20l1-5L16 4l4 4L9 19zM14 6l4 4"/>',
    'pin' => '<path d="M12 21c-4-5-6.500-8-6.500-11.500a6.500 6.500 0 0 1 13 0C18.500 13 16 16 12 21z"/><circle cx="12" cy="9.5" r="2.3"/>',
    'building' => '<path d="M5 21V4h9v17M14 9h5v12M3 21h18M8 8h3M8 12h3M8 16h3"/>',
    'tool' => '<path d="M14 6a4 4 0 0 0 5 5l-9 9a2 2 0 0 1-3-3l9-9M14 6l3-2"/>',
    'menu' => '<path d="M4 7h16M4 12h16M4 17h10"/>',
    'close' => '<path d="M6 6l12 12M18 6L6 18"/>',
    'plus' => '<path d="M12 5v14M5 12h14"/>',
    'tick' => '<path d="M5 12.500l4.500 4.500L19 7.500"/>',
    'cloud' => '<path d="M7 18a4.5 4.5 0 0 1-.6-9A6 6 0 0 1 18 9.6a4 4 0 0 1-.8 8.4"/><path d="M12 12v8M9 15l3-3 3 3"/>',
    'filter' => '<path d="M4 6h16M7 12h10M10 18h4"/>',
    'history' => '<path d="M4 12a8 8 0 1 0 2.400-5.700M4 4v4h4M12 8v4l3 2"/>',
    'user' => '<circle cx="12" cy="8.500" r="3.500"/><path d="M5 20a7 7 0 0 1 14 0"/>',
    'calendar' => '<rect x="4" y="5" width="16" height="15" rx="2"/><path d="M4 10h16M9 3v4M15 3v4"/>',
    'spark' => '<path d="M12 3l2 6 6 2-6 2-2 6-2-6-6-2 6-2z"/>',
    'mail' => '<rect x="3" y="5" width="18" height="14" rx="2"/><path d="M3 7l9 6 9-6"/>',
    'copy' => '<rect x="8" y="8" width="12" height="12" rx="2"/><path d="M16 8V6a2 2 0 0 0-2-2H6a2 2 0 0 0-2 2v8a2 2 0 0 0 2 2h2"/>',
    'phone' => '<path d="M5 4h4l2 5-2.500 1.500a11 11 0 0 0 5 5L15 13l5 2v4a2 2 0 0 1-2 2A16 16 0 0 1 3 6a2 2 0 0 1 2-2"/>',
];

function icon(string $name): string
{
    return '<svg class="icon" viewBox="0 0 24 24" aria-hidden="true">' . ICONS[$name] . '</svg>';
}

/** The address of a company image, or null. They are not in the repository, so a page must work without them. */
function brand_image(string $file): ?string
{
    return is_file(__DIR__ . "/../assets/brand/$file") ? url("assets/brand/$file") : null;
}
