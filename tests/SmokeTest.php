<?php
return [
    'helpers_loaded' => fn() => eq('merhaba-dunya', slugify('Merhaba Dünya')),
    'db_fixture' => function () {
        test_db();
        ok((bool)DB::value("SHOW TABLES LIKE 'tt_pages'"), 'tt_pages yok');
    },
];
