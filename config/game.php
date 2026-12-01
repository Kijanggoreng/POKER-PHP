<?php
declare(strict_types=1);

// Every preset keeps the $1,000 starting balance at 10+ big blinds.
return [
    'version' => '1.0.0',
    'start_chips' => 1000,
    'avatars' => ['😎','🤠','🧑‍🚀','🦁','🐯','🐼','🦄','🐲','👑','🎩','🕶️','🥷','🧙','🤖','👽','🦉'],
    'stakes' => [
        ['id' => 'micro', 'name' => 'Micro Stakes', 'sb' => 5,  'bb' => 10,  'blurb' => 'Deep stacks. Room to maneuver.'],
        ['id' => 'low',   'name' => 'Low Stakes',   'sb' => 10, 'bb' => 20,  'blurb' => 'The classic home-game feel.'],
        ['id' => 'mid',   'name' => 'High Stakes',  'sb' => 25, 'bb' => 50,  'blurb' => 'Short stacks. Big decisions.'],
        ['id' => 'high',  'name' => 'Nosebleed',    'sb' => 50, 'bb' => 100, 'blurb' => 'Ten big blinds. No mercy.'],
    ],
];
