<?php

return [
    /*
    | Master key file of the Case Consultation Center. Keep it outside the web root and out of
    | backups; a sealed recovery copy (opened with the recovery passphrase) travels with backups.
    | On DirectAdmin you may move it above public_html, e.g. /home/USER/oct-keys/consultations.key.
    */
    'key_path' => env('CONSULTATION_KEY_PATH'),

    // Hard upper limit for one file whatever the dashboard setting says (bytes).
    'max_file_bytes' => 100 * 1024 * 1024,

    // Upload chunk size; kept below DirectAdmin's default upload_max_filesize (2M).
    'chunk_bytes' => 1024 * 1024,
];
