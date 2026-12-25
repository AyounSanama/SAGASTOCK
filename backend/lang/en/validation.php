<?php

/*
 * Les phrases d'erreur en anglais sont celles de Laravel. Ici, seulement le nom lisible des champs :
 * « items.*.batch_number » devient « batch number ».
 */
$fields = array_keys((require __DIR__.'/../fr/validation.php')['attributes']);

return [
    'attributes' => array_combine($fields, array_map(
        fn (string $field) => str_replace('_', ' ', preg_replace(['/^.*\\./', '/_ids$/', '/_id$/'], ['', 's', ''], $field)),
        $fields,
    )),
];
