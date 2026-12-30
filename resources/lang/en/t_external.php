<?php

return [
    /*
    |--------------------------------------------------------------------------
    | Outgame / Landing page - English
    |--------------------------------------------------------------------------
    */

    // Browser outdated warning
    'browser_warning' => [
        'title'  => 'Your browser is not up to date.',
        'desc1'  => 'Your Internet Explorer version does not correspond to the existing standards and is not supported by this website anymore.',
        'desc2'  => 'To use this website please update your web browser to a current version or use another web browser. If you are already using the latest version, please reload the page to display it properly.',
        'desc3'  => "Here's a list of the most popular browsers. Click on one of the symbols to get to the download page:",
    ],

    // Login form (header)
    'login' => [
        'page_title'        => 'Iron Armada - Conquer the universe',
        'btn'               => 'Login',
        'email_label'       => 'Email address:',
        'password_label'    => 'Password:',
        'universe_label'    => 'Universe:',
        'universe_option_1' => '1. Universe',
        'submit'            => 'Log in',
        'forgot_password'   => 'Forgot your password?',
        'forgot_email'      => 'Forgot your email address?',
        'terms_accept_html' => 'With the login I accept the <a class="overlay" data-type="ajax" href="/ajax/main/terms" title="T&amp;Cs">T&amp;Cs</a>',
    ],

    // Registration form (sidebar)
    'register' => [
        'play_free'    => 'PLAY FOR FREE!',
        'email_label'  => 'Email address:',
        'password_label' => 'Password:',
        'universe_label' => 'Universe:',
        'distinctions' => 'Distinctions',
        'terms_html'   => 'Our <a class="overlay" data-type="ajax" href="/ajax/main/terms" title="T&amp;Cs">T&amp;Cs</a> and <a class="overlay" data-type="ajax" href="/ajax/main/privacy-policy" title="Privacy Policy">Privacy Policy</a> apply in the game',
        'submit'       => 'Register',
    ],

    // Top navigation tabs
    'nav' => [
        'home'  => 'Home',
        'about' => 'About Iron Armada',
        'media' => 'Media',
        'wiki'  => 'Wiki',
    ],

    // Home tab content
    'seo' => [
        'title'        => 'Iron Armada: Space Strategy Browser Game',
        'og_image_alt' => 'A fleet of warships fighting among asteroids and an exploding nebula',
    ],

    'home' => [
        'title'            => 'Iron Armada - Conquer the universe',
        'description_html' => '<em>Iron Armada</em> is a private space strategy game for a small crew of commanders. Build mines, research tech, raise a fleet and take the galaxy. Fast universe, no pay-to-win, no dark matter shop. You only need a web browser to play.',
        'board_btn'        => 'Board',
        'trailer_title'    => 'Trailer',
        'skip_link'        => 'Skip to log in',
        'footer_nav'       => 'Legal',
        'language_nav'     => 'Language',
        'hero_title'       => 'Build the yard. Launch the fleet.',
        'hero_text'        => 'Iron Armada is a private space strategy game for a small crew. Mine resources, research better hulls and take the galaxy one system at a time.',
        'tabs_label'       => 'Account',
        'tab_login'        => 'Log in',
        'tab_register'     => 'Create account',
        'field_email'      => 'Email',
        'field_password'   => 'Password',
        'field_universe'   => 'Universe',
        'password_hint'    => 'At least 8 characters.',
        'login_submit'     => 'Log in',
        'register_submit'  => 'Create account',
        'register_terms_html' => 'By creating an account you accept the <a class="overlay" data-type="ajax" href="/ajax/main/terms">T&amp;Cs</a> and <a class="overlay" data-type="ajax" href="/ajax/main/privacy-policy">Privacy Policy</a>.',
        'loop_label'       => 'How the game works',
        'loop' => [
            'mine' => [
                'title' => 'Mine',
                'text'  => 'Metal, crystal and deuterium pay for everything. Build your mines first and keep the power on.',
            ],
            'research' => [
                'title' => 'Research',
                'text'  => 'Sharper weapons, thicker armour and faster drives. Every upgrade changes what your fleet can do.',
            ],
            'fight' => [
                'title' => 'Fight',
                'text'  => 'Raid your neighbours, defend your colonies and recycle the debris. Fleets fly in real time.',
            ],
        ],
    ],

    // Public landing page (/)
    'landing' => [
        'seo_title'       => 'Iron Armada: Free Space Strategy Browser Game',
        'seo_description' => 'Iron Armada is a free, private space strategy browser game. Mine metal, crystal and deuterium, research better ships and fight for the top of the highscore. No pay-to-win, no download.',
        'nav_label'       => 'Page sections',
        'nav' => [
            'universe' => 'The universe',
            'play'     => 'How to play',
            'fleet'    => 'Ships',
            'features' => 'Features',
            'help'     => 'Help',
            'guide'    => 'Full guide',
        ],
        'hero' => [
            'kicker'   => 'Private space strategy for a small crew',
            'title'    => 'Build the yard. Launch the fleet.',
            'text'     => 'Iron Armada is a persistent universe that runs in your browser. Dig resources out of your homeworld, research better hulls and take the galaxy one system at a time. Every fleet flies in real time, and the game keeps running while you sleep.',
            'play'     => 'Play now',
            'continue' => 'Continue playing',
            'register' => 'Create account',
            'learn'    => 'How it works',
            'free'     => 'Free to play. No download. No dark matter shop.',
        ],
        'stats' => [
            'label'      => 'Universe status',
            'commanders' => 'Commanders',
            'planets'    => 'Worlds claimed',
            'online'     => 'Active this week',
        ],
        'universe' => [
            'title' => 'The universe',
            'intro' => 'You start with one planet and a handful of resources. Everything else in the universe is a rival, a resource or a risk. Here is how the map is laid out.',
            'coords' => [
                'title' => 'Coordinates',
                'text'  => 'Every world has an address written as galaxy, system and position, like [1:42:8]. Distance decides flight time and fuel cost, so your neighbours are the people you will fight, trade with or ally with first.',
            ],
            'planets' => [
                'title' => 'Planets and colonies',
                'text'  => 'Your homeworld is only the start. Send colony ships to free positions to widen your economy. Where a planet sits changes its temperature, size and what it is good at.',
            ],
            'moons' => [
                'title' => 'Moons',
                'text'  => 'Big battles can leave a moon behind. A moon gets a sensor phalanx to watch enemy fleets and a jump gate to move a whole fleet between moons instantly.',
            ],
            'debris' => [
                'title' => 'Debris and wrecks',
                'text'  => 'Destroyed ships leave debris in orbit that recyclers can scoop up, and bigger fights can leave a wreck field that the Space Dock can repair. Every battle feeds somebody.',
            ],
            'resources' => [
                'title' => 'Resources',
                'metal' => [
                    'title' => 'Metal',
                    'text'  => 'Hulls, buildings and everything else. You will never have enough.',
                ],
                'crystal' => [
                    'title' => 'Crystal',
                    'text'  => 'Electronics and research. Your lab and your better ships eat it.',
                ],
                'deuterium' => [
                    'title' => 'Deuterium',
                    'text'  => 'Fuel for every flight and for the fusion reactors that power late-game worlds.',
                ],
                'energy' => [
                    'title' => 'Energy',
                    'text'  => 'Not stored, only balanced. Short on power and every mine slows down.',
                ],
                'dark_matter' => [
                    'title' => 'Dark matter',
                    'text'  => 'A rare currency earned from directives, expeditions and auctions. It is never sold for real money here.',
                ],
            ],
        ],
        'loop_title' => 'The loop',
        'play' => [
            'title' => 'How to play: your first hour',
            'intro' => 'Nobody is expecting you to know OGame. Follow this order and you will be fine.',
            'steps' => [
                '1' => [
                    'title' => 'Get the economy running',
                    'text'  => 'Build the Metal Mine, Crystal Mine and Solar Plant first. Watch the energy figure, because a power shortage slows every mine.',
                ],
                '2' => [
                    'title' => 'Unlock research',
                    'text'  => 'A Research Lab opens technology. Energy and Computer tech are cheap and useful early. Weapons, Shielding and Armour come before any real fight.',
                ],
                '3' => [
                    'title' => 'Build a shipyard and some probes',
                    'text'  => 'Espionage probes are cheap and tell you exactly what a neighbour has before you commit a fleet.',
                ],
                '4' => [
                    'title' => 'Scout the galaxy',
                    'text'  => 'Open the Galaxy view, find inactive players near you and spy on them. Their stored resources are your first real income, and their fleets show what you are up against.',
                ],
                '5' => [
                    'title' => 'Expand',
                    'text'  => 'Research Astrophysics, build a colony ship and claim a second world. More planets means more of everything.',
                ],
                '6' => [
                    'title' => 'Find your crew',
                    'text'  => 'Join or found an alliance, set up Non-Aggression Pacts, and use the Discord for fleet timing and trading information.',
                ],
            ],
            'tip' => 'Tip: the Directives page hands out daily and weekly objectives that pay dark matter. Check it every day.',
        ],
        'fleet' => [
            'title' => 'The fleet',
            'intro' => 'From scouts to world-breakers. Each hull has a job, and the Combat Simulator will tell you honestly whether you are about to lose it.',
            'ships' => [
                'light_fighter' => [
                    'name' => 'Light Fighter',
                    'text' => 'Cheap, fast and expendable. Fodder that wins fights by numbers.',
                ],
                'cruiser' => [
                    'name' => 'Cruiser',
                    'text' => 'The first real warship. Strong against swarms of light fighters.',
                ],
                'battleship' => [
                    'name' => 'Battleship',
                    'text' => 'The backbone of most fleets. Tough, armed and good value.',
                ],
                'bomber' => [
                    'name' => 'Bomber',
                    'text' => 'Built to break planetary defences so the heavy ships can follow.',
                ],
                'destroyer' => [
                    'name' => 'Destroyer',
                    'text' => 'Hunts the big stuff and chews through light escorts.',
                ],
                'reaper' => [
                    'name' => 'Reaper',
                    'text' => 'A late-game raider that also salvages debris straight from the fight.',
                ],
                'recycler' => [
                    'name' => 'Recycler',
                    'text' => 'The quiet money-maker. Scoops debris fields into your holds.',
                ],
                'deathstar' => [
                    'name' => 'Deathstar',
                    'text' => 'The end of the tech tree. Slow, enormous and the only thing that can destroy a moon.',
                ],
            ],
        ],
        'features' => [
            'title' => 'What is built in',
            'intro' => 'Beyond the classic loop, Iron Armada adds a pile of tools so you can play smarter and spend less time clicking.',
            'items' => [
                'alliances' => [
                    'title' => 'Alliances and wars',
                    'text'  => 'Alliance classes, Non-Aggression Pacts, military alliances, declared wars with a live scoreboard and shared intel.',
                ],
                'bots' => [
                    'title' => 'Bots and pirates',
                    'text'  => 'Computer-run empires keep the universe busy, colonise free slots and send expeditions. Pirates raid with fleets sized so you can beat them.',
                ],
                'simulator' => [
                    'title' => 'Combat simulator',
                    'text'  => 'Run any fight on the real battle engine before you risk it: odds, loot, debris and the recyclers you will need.',
                ],
                'intel' => [
                    'title' => 'Intel board',
                    'text'  => 'Every espionage report in one place, with target status, loot estimates and 1-click re-spy and raid shortcuts.',
                ],
                'auction' => [
                    'title' => 'Daily auctions',
                    'text'  => 'Bid dark matter in a daily salvage auction with anti-sniping and instant outbid refunds.',
                ],
                'directives' => [
                    'title' => 'Directives',
                    'text'  => 'Daily and weekly objectives that pay out dark matter, so there is always a reason to log in.',
                ],
                'fame' => [
                    'title' => 'Hall of Fame',
                    'text'  => 'The biggest battles are archived and can be shared as signed links that anyone can open.',
                ],
                'mobile' => [
                    'title' => 'Plays on your phone',
                    'text'  => 'A responsive layout and an installable app (PWA) so your fleets are one tap away.',
                ],
            ],
        ],
        'news' => [
            'title' => 'Recent updates',
            'items' => [
                'a' => [
                    'title' => 'Fleet Movement arrival timeline',
                    'text'  => 'See every arriving fleet in order, with a safer bulk recall.',
                ],
                'b' => [
                    'title' => 'Alliance War Targets',
                    'text'  => 'A live war digest and unscouted enemy roster on the war room.',
                ],
                'c' => [
                    'title' => 'Galaxy quick-spy sweep',
                    'text'  => 'Spy a whole system in one click, with your probe settings remembered.',
                ],
                'd' => [
                    'title' => 'New art across the game',
                    'text'  => 'Custom banners for every page, a new logo and a space-battle login screen.',
                ],
            ],
        ],
        'help' => [
            'title' => 'Help',
            'intro' => 'Quick answers. Anything missing, ask in Discord.',
            'items' => [
                'cost' => [
                    'q' => 'Is it really free?',
                    'a' => 'Yes. There is no shop and no way to buy resources or dark matter. You earn dark matter in game.',
                ],
                'install' => [
                    'q' => 'Do I need to install anything?',
                    'a' => 'No. It runs in any modern browser on desktop or mobile. You can add it to your home screen like an app.',
                ],
                'real_time' => [
                    'q' => 'What happens when I am offline?',
                    'a' => 'Your queues and fleets keep going. Buildings finish, research completes and fleets arrive on time. Other players can still attack you, so check the protection rules and fleetsave when you go away.',
                ],
                'ogame' => [
                    'q' => 'Is this OGame?',
                    'a' => 'It is built on OGameX, an open-source recreation of the classic, and extended by Archon Tech with new features and art. It is a private fan project and is not affiliated with GameForge or OGame.',
                ],
                'universe' => [
                    'q' => 'What is the universe selector on the login page?',
                    'a' => 'It picks which game world you play in. For now there is one universe, so you can ignore it.',
                ],
                'vacation' => [
                    'q' => 'Can I take a break?',
                    'a' => 'Use vacation mode from the options page when you know you will be away. It protects your planets, with some limits on what you can do while it is on.',
                ],
                'password' => [
                    'q' => 'I forgot my password.',
                    'a' => 'Ask in Discord and an admin will sort it out.',
                ],
                'bug' => [
                    'q' => 'I found a bug.',
                    'a' => 'Please tell us in Discord with what you were doing and, if you can, a screenshot. Bug reports make the game better for everyone.',
                ],
            ],
        ],
        'fair' => [
            'title' => 'Fair play',
            'text'  => 'One account per person, no exploiting bugs, and no harassment. The full rules apply to everyone, including admins.',
            'rules' => 'Read the rules',
        ],
        'cta' => [
            'title' => 'Ready, commander?',
            'text'  => 'Your first planet is waiting. It takes about a minute to sign up.',
            'discord' => 'Join the Discord',
        ],
    ],

    // Public game guide (/guide)
    'guide' => [
        'seo_title'       => 'Iron Armada Guide: Buildings, Research, Ships and Defence',
        'seo_description' => 'Every building, research, ship and defence in Iron Armada with real costs, requirements and combat stats. Free browser space strategy game guide.',
        'title'           => 'Game guide',
        'intro'           => 'Every building, technology, ship and defence in the game with its real base costs, requirements and combat stats, read straight from the game itself.',
        'back'            => 'Back to home',
        'play'            => 'Play now',
        'search'          => 'Search the guide',
        'search_label'    => 'Filter by name',
        'no_results'      => 'Nothing matches that search.',
        'tabs_label'      => 'Guide sections',
        'sections' => [
            'buildings' => 'Buildings',
            'research'  => 'Research',
            'ships'     => 'Ships',
            'defence'   => 'Defence',
        ],
        'section_intro' => [
            'buildings' => 'Buildings and facilities grow your economy and unlock everything else. Costs shown are for level 1 and rise with every level.',
            'research'  => 'Technology is shared by all your planets. Costs shown are for level 1 and rise with every level.',
            'ships'     => 'Warships, transports and utility hulls. Costs and stats are base values per ship, before research bonuses.',
            'defence'   => 'Planetary defences guard your worlds while you are away. Costs and stats are base values per unit.',
        ],
        'cost'         => 'Base cost',
        'metal'        => 'Metal',
        'crystal'      => 'Crystal',
        'deuterium'    => 'Deuterium',
        'requires'     => 'Requires',
        'no_requires'  => 'No requirements',
        'level'        => 'level',
        'stats'        => 'Stats',
        'attack'       => 'Attack',
        'shield'       => 'Shield',
        'structure'    => 'Structure',
        'speed'        => 'Speed',
        'capacity'     => 'Cargo',
        'rapidfire'    => 'Rapid fire against',
        'footer'       => 'Values come from the live game definitions. Universe speed settings and your research change the real numbers in game.',
    ],

    // Archon Tech links (edit URLs here)
    'links' => [
        'archon_tech'        => 'Archon Tech',
        'archon_tech_url'    => 'https://archontech.au',
        'archon_hosting'     => 'Archon Hosting',
        'archon_hosting_url' => 'https://archonhosting.au',
        'support'            => 'Support',
        'support_url'        => 'https://archontech.au',
    ],

    // Footer
    'footer' => [
        'legal'          => 'Legal',
        'privacy_policy' => 'Privacy Policy',
        'terms'          => 'T&Cs',
        'contact'        => 'Contact',
        'rules'          => 'Rules',
        'copyright'      => 'Iron Armada · An Archon Tech project. Private fan project, not affiliated with GameForge or OGame. Based on OGameX (MIT licence).',
    ],

    // Inline JS strings
    'js' => [
        'login'            => 'Login',
        'close'            => 'Close',
        'age_check_failed' => 'We are sorry, but you are not eligible to register. Please see our T&C for more information.',
    ],

    // jQuery ValidationEngine strings
    'validation' => [
        'required'                  => 'This field is required',
        'make_decision'             => 'Make a decision',
        'accept_terms'              => 'You must accept the T&Cs.',
        'length'                    => 'Between 3 and 20 characters allowed.',
        'pw_length'                 => 'Between 4 and 20 characters allowed.',
        'email'                     => 'You need to enter a valid email address!',
        'invalid_chars'             => 'Contains invalid characters.',
        'no_begin_end_underscore'   => 'Your name may not start or end with an underscore.',
        'no_begin_end_whitespace'   => 'Your name may not start or end with a space.',
        'max_three_underscores'     => 'Your name may not contain more than 3 underscores in total.',
        'max_three_whitespaces'     => 'Your name may not include more than 3 spaces in total.',
        'no_consecutive_underscores' => 'You may not use two or more underscores one after the other.',
        'no_consecutive_whitespaces' => 'You may not use two or more spaces one after the other.',
        'username_available'        => 'This username is available.',
        'username_loading'          => 'Please wait, loading...',
        'username_taken'            => 'This username is not available anymore.',
        'only_letters'              => 'Use characters only.',
    ],

    // Universe selection characteristics tooltip texts
    'universe_characteristics' => [
        'fleet_speed'     => 'Fleet Speed: the higher the value, the less time you have left to react to an attack.',
        'economy_speed'   => 'Economy Speed: the higher the value, the faster constructions and research will be completed and resources gathered.',
        'debris_ships'    => 'Some of the ships destroyed in battle will enter the debris field.',
        'debris_defence'  => 'Some of the defensive structures destroyed in battle will enter the debris field.',
        'dark_matter_gift' => 'You will receive Dark Matter as a reward for confirming your email address.',
        'aks_on'          => 'Alliance battle system activated',
        'planet_fields'   => 'The maximum amount of building slots has been increased.',
        'wreckfield'      => 'Space Dock activated: some destroyed ships can be restored using the Space Dock.',
        'universe_big'    => 'Amount of Galaxies in the Universe',
    ],
];
