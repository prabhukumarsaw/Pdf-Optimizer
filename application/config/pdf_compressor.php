<?php

$config['pdf_compressor'] = [
    'compression_level' => 'screen',
    'compatibility_level' => '1.4',
    'preserve_original' => true,
    'backup_folder' => 'backups',
    'max_file_size' => 52428800,
    'allowed_extensions' => ['pdf'],
    'ghostscript_path' => '"C:/Program Files (x86)/gs/gs10.06.0/bin/gswin32c.exe"',
    'timeout' => 300,
    'log_compression' => true
];
