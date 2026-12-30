<?php

// Updates with one click, only for installations made by the installer (App\Installation\Updates)
return [

    // Signed description of the latest version, made by deploy/package.sh. Our own address, which forwards to
    // GitHub: installed apps keep it, so it has to work for good
    'url' => env('UPDATE_URL', 'https://updates.lametta.works/update.json'),

    // Only packages signed with the matching private key are installed. Made by: php deploy/sign.php key
    // Empty = no updates from the app
    'public_key' => env('UPDATE_PUBLIC_KEY', '9fJZ4JmePXPHO68vhzHF4e1EbXf037aHuyUjaBTgKlE='),

];
