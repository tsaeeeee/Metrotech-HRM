{{-- Consistent local SVG icon set. Names are internal static UI values, never user HTML. --}}
<svg class="ui-icon" width="19" height="19" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false">
@switch($name ?? 'grid')
@case('chevron-down')
<path d="m6 9 6 6 6-6"/>
@break
@case('chart')
<path d="M3 3v18h18M8 16v-5m5 5V5m5 11V8"/>
@break
@case('arrow-up-right')
<path d="M6 18 18 6M6 6h12v12"/>
@break
@case('team')
<circle cx="12" cy="6" r="3"/><circle cx="5" cy="17" r="3"/><circle cx="19" cy="17" r="3"/><path d="M12 9v3H5v2m7-2h7v2"/>
@break
@case('edit')
<path d="m16 3 5 5M4 20l5-1L21 7a2.1 2.1 0 0 0-5-5L4 14l-1 7Z"/>
@break
@case('trash')
<path d="M3 6h18M9 6V3h6v3M5 6l1 15h12l1-15M10 10v7M14 10v7"/>
@break
@case('calendar-notes')
<rect x="4" y="4" width="16" height="17" rx="2"/><path d="M8 2v4M16 2v4M4 9h16M8 13h8M8 17h5"/>
@break
@case('grid')
<rect x="3" y="3" width="7" height="7" rx="1.5"/><rect x="14" y="3" width="7" height="7" rx="1.5"/><rect x="3" y="14" width="7" height="7" rx="1.5"/><rect x="14" y="14" width="7" height="7" rx="1.5"/>
@break
@case('users')
<path d="M16 21v-2a4 4 0 0 0-4-4H6a4 4 0 0 0-4 4v2"/><circle cx="9" cy="7" r="4"/><path d="M22 21v-2a4 4 0 0 0-3-3.87M16 3.13a4 4 0 0 1 0 7.75"/>
@break
@case('layers')
<path d="m12 2 9 5-9 5-9-5 9-5ZM3 12l9 5 9-5M3 17l9 5 9-5"/>
@break
@case('briefcase')
<rect x="3" y="7" width="18" height="14" rx="2"/><path d="M8 7V5a2 2 0 0 1 2-2h4a2 2 0 0 1 2 2v2M3 12h18"/>
@break
@case('map-pin')
<path d="M20 10c0 5-8 12-8 12S4 15 4 10a8 8 0 1 1 16 0Z"/><circle cx="12" cy="10" r="2.5"/>
@break
@case('wallet')
<path d="M20 8V5a2 2 0 0 0-2-2H6a3 3 0 0 0-3 3v12a3 3 0 0 0 3 3h14V8H6a2 2 0 0 1 0-4"/><path d="M20 12h-5v5h5M16 14.5h.01"/>
@break
@case('calendar')
<rect x="3" y="5" width="18" height="16" rx="2"/><path d="M16 3v4M8 3v4M3 10h18M8 15h2M14 15h2"/>
@break
@case('clock')
<circle cx="12" cy="12" r="9"/><path d="M12 7v5l3 2"/>
@break
@case('search')
<circle cx="11" cy="11" r="7"/><path d="m20 20-4-4"/>
@break
@case('upload')
<path d="M12 16V3m0 0-5 5m5-5 5 5M4 16v4a1 1 0 0 0 1 1h14a1 1 0 0 0 1-1v-4"/>
@break
@case('arrow-left')
<path d="M19 12H5m6-6-6 6 6 6"/>
@break
@case('chevron-left')
<path d="m15 6-6 6 6 6"/>
@break
@case('chevron-right')
<path d="m9 6 6 6-6 6"/>
@break
@case('close')
<path d="m6 6 12 12M18 6 6 18"/>
@break
@case('arrow-right')
<path d="M5 12h14m-6-6 6 6-6 6"/>
@break
@case('activity')
<path d="M3 12h4l3-7 4 14 3-7h4"/>
@break
@case('shield')
<path d="m12 22 1.5-.7C19 18.7 21 15 21 9V5l-9-3-9 3v4c0 6 2 9.7 7.5 12.3L12 22Z"/><path d="m9 12 2 2 4-4"/>
@break
@case('clipboard-check')
<path d="M9 4H6a2 2 0 0 0-2 2v14a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V6a2 2 0 0 0-2-2h-3"/><rect x="9" y="2" width="6" height="4" rx="1"/><path d="m9 14 2 2 4-4"/>
@break
@case('umbrella')
<path d="M3 12a9 9 0 0 1 18 0H3ZM12 12v7a2 2 0 0 0 4 0M12 2v1"/>
@break
@case('division')
<rect x="8" y="3" width="8" height="5" rx="1"/><path d="M12 8v4M5 16v-4h14v4"/><rect x="2" y="16" width="6" height="5" rx="1"/><rect x="16" y="16" width="6" height="5" rx="1"/>
@break
@case('timesheet')
<path d="M20 11V4a1 1 0 0 0-1-1H5a1 1 0 0 0-1 1v16a1 1 0 0 0 1 1h6M4 8h16M9 3v18M4 13h7M4 17h7"/><circle cx="17" cy="17" r="5"/><path d="M17 14v3l2 1"/>
@break
@case('camera')
<path d="M3 7h4l2-3h6l2 3h4v13H3V7Z"/><circle cx="12" cy="13" r="3.5"/>
@break
@case('info')
<circle cx="12" cy="12" r="9"/><path d="M12 11v5M12 8h.01"/>
@break
@case('menu')
<path d="M4 6h16M4 12h16M4 18h16"/>
@break
@case('plus')
<path d="M12 5v14M5 12h14"/>
@break
@case('log-out')
<path d="M9 21H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h4M16 17l5-5-5-5M21 12H9"/>
@break
@case('sun')
<circle cx="12" cy="12" r="4"/><path d="M12 2v2M12 20v2M4.93 4.93l1.42 1.42m11.3 11.3 1.42 1.42M2 12h2m16 0h2M4.93 19.07l1.42-1.42m11.3-11.3 1.42-1.42"/>
@break
@case('moon')
<path d="M20.9 13A9 9 0 0 1 11 3.1 9 9 0 1 0 20.9 13Z"/>
@break
@default
<circle cx="12" cy="12" r="9"/>
@endswitch
</svg>

