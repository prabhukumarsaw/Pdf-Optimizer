<?php
defined('BASEPATH') OR exit('No direct script access allowed');

class Pdf_compressor
{
    protected $CI;
    protected $config;

    private $compression_levels = [
        'screen' => '/screen',
        'ebook' => '/ebook',
        'printer' => '/printer',
        'prepress' => '/prepress',
        'default' => '/default'
    ];

    private $default_config = [
        'compression_level' => 'ebook',
        'compatibility_level' => '1.4',
        'preserve_original' => true,
        'backup_folder' => 'backups',
        'max_file_size' => 52428800,
        'allowed_extensions' => ['pdf'],
        'ghostscript_path' => '"C:/Program Files (x86)/gs/gs10.06.0/bin/gswin32c.exe"',
        'timeout' => 300,
        'log_compression' => true
    ];

    public function __construct($config = [])
    {
        $this->CI =& get_instance();
        $this->config = array_merge($this->default_config, $config);

        log_message('info', 'Pdf_compressor Library Initialized');
    }

    public function compress_file($file_path, $output_path = null, $options = [])
    {
        $options = array_merge($this->config, $options);

        if (!file_exists($file_path)) {
            return $this->return_result(false, "File not found: $file_path");
        }

        if (!$this->is_valid_pdf($file_path)) {
            return $this->return_result(false, "Invalid PDF file: $file_path");
        }

        $file_size = filesize($file_path);
        if ($file_size > $options['max_file_size']) {
            return $this->return_result(false, "File size exceeds limit: " . $this->format_bytes($file_size));
        }

        if (!$this->check_ghostscript($options['ghostscript_path'])) {
            return $this->return_result(false, "Ghostscript is not installed or not accessible at: " . $options['ghostscript_path']);
        }

        $output_path = $output_path ?: $this->get_temp_output_path($file_path);

        // if ($options['preserve_original']) {
        //     $this->backup_file($file_path, $options['backup_folder']);
        // }

        $compression_result = $this->execute_compression($file_path, $output_path, $options);

        if ($compression_result['success']) {
            $original_size = filesize($file_path);

            if (!file_exists($output_path)) {
                return $this->return_result(false, "Compressed file was not created at: $output_path");
            }

            $compressed_size = filesize($output_path);

            if ($compressed_size >= $original_size) {
                @unlink($output_path);
                return $this->return_result(false, "Compressed file is larger than original", [
                    'original_size' => $original_size,
                    'compressed_size' => $compressed_size
                ]);
            }

            if (!@unlink($file_path)) {
                @unlink($output_path);
                return $this->return_result(false, "Failed to delete original file");
            }

            if (!@rename($output_path, $file_path)) {
                return $this->return_result(false, "Failed to replace original file");
            }

            $savings = $original_size - $compressed_size;
            $savings_percent = round(($savings / $original_size) * 100, 2);

            if ($options['log_compression']) {
                $this->log_compression($file_path, $original_size, $compressed_size, $savings_percent);
            }

            return $this->return_result(true, "File compressed successfully", [
                'original_size' => $original_size,
                'compressed_size' => $compressed_size,
                'savings' => $savings,
                'savings_percent' => $savings_percent,
                'original_size_formatted' => $this->format_bytes($original_size),
                'compressed_size_formatted' => $this->format_bytes($compressed_size),
                'savings_formatted' => $this->format_bytes($savings)
            ]);
        }

        return $compression_result;
    }

    public function compress_folder($folder_path, $options = [])
    {
        $options = array_merge($this->config, $options);

        $folder_path = rtrim($folder_path, '/') . '/';

        if (!is_dir($folder_path)) {
            return $this->return_result(false, "Folder not found: $folder_path");
        }

        $pdf_files = $this->get_pdf_files($folder_path);

        if (empty($pdf_files)) {
            return $this->return_result(false, "No PDF files found in folder: $folder_path");
        }

        $results = [
            'total_files' => count($pdf_files),
            'compressed' => 0,
            'failed' => 0,
            'skipped' => 0,
            'total_original_size' => 0,
            'total_compressed_size' => 0,
            'total_savings' => 0,
            'details' => []
        ];

        foreach ($pdf_files as $file_path) {
            $filename = basename($file_path);

            if (strpos($filename, 'compressed_temp_') === 0) {
                $results['skipped']++;
                continue;
            }

            try {
                $result = $this->compress_file($file_path, null, $options);

                if ($result['success']) {
                    $results['compressed']++;
                    $results['total_original_size'] += $result['data']['original_size'];
                    $results['total_compressed_size'] += $result['data']['compressed_size'];
                    $results['total_savings'] += $result['data']['savings'];
                } else {
                    $results['failed']++;
                }

                $results['details'][$filename] = $result;

            } catch (Exception $e) {
                $results['failed']++;
                $results['details'][$filename] = $this->return_result(false, $e->getMessage());
                log_message('error', "PDF Compression Error for $filename: " . $e->getMessage());
            }
        }

        $results['total_savings_percent'] = $results['total_original_size'] > 0
            ? round(($results['total_savings'] / $results['total_original_size']) * 100, 2)
            : 0;

        $results['total_original_size_formatted'] = $this->format_bytes($results['total_original_size']);
        $results['total_compressed_size_formatted'] = $this->format_bytes($results['total_compressed_size']);
        $results['total_savings_formatted'] = $this->format_bytes($results['total_savings']);

        return $this->return_result(true, "Folder compression completed", $results);
    }

    private function execute_compression($input_path, $output_path, $options)
    {
        $compression_level = $this->compression_levels[$options['compression_level']] ?? $this->compression_levels['ebook'];

        $gs_path = $options['ghostscript_path'];

        if (strpos($gs_path, ' ') !== false && substr($gs_path, 0, 1) !== '"') {
            $gs_path = '"' . trim($gs_path, '"') . '"';
        }

        $input_escaped = '"' . str_replace('"', '', $input_path) . '"';
        $output_escaped = '"' . str_replace('"', '', $output_path) . '"';

        $cmd = sprintf(
            '%s -sDEVICE=pdfwrite -dCompatibilityLevel=%s -dPDFSETTINGS=%s ' .
            '-dNOPAUSE -dQUIET -dBATCH -dSAFER ' .
            '-dColorImageResolution=150 -dGrayImageResolution=150 -dMonoImageResolution=150 ' .
            '-sOutputFile=%s %s 2>&1',
            $gs_path,
            $options['compatibility_level'],
            $compression_level,
            $output_escaped,
            $input_escaped
        );

        $output = [];
        $return_var = null;

        exec($cmd, $output, $return_var);

        if ($return_var !== 0) {
            $error_msg = "Ghostscript compression failed with code $return_var";
            if (!empty($output)) {
                $error_msg .= ": " . implode("\n", $output);
            }
            log_message('error', $error_msg);
            log_message('error', "Command was: $cmd");
            return $this->return_result(false, $error_msg);
        }

        $output_unquoted = str_replace('"', '', $output_path);
        if (!file_exists($output_unquoted)) {
            log_message('error', "Compressed file was not created at: $output_unquoted");
            log_message('error', "Command was: $cmd");
            return $this->return_result(false, "Compressed file was not created");
        }

        return $this->return_result(true, "Compression executed successfully");
    }

    // private function backup_file($file_path, $backup_folder)
    // {
    //     $folder_path = dirname($file_path);
    //     $backup_path = rtrim($folder_path, '/') . '/' . trim($backup_folder, '/');

    //     if (!is_dir($backup_path)) {
    //         if (!@mkdir($backup_path, 0755, true)) {
    //             log_message('warning', "Failed to create backup folder: $backup_path");
    //             return false;
    //         }
    //     }

    //     $filename = basename($file_path);
    //     $backup_file = $backup_path . '/' . date('Y-m-d_His') . '_' . $filename;

    //     if (!@copy($file_path, $backup_file)) {
    //         log_message('warning', "Failed to backup file: $file_path");
    //         return false;
    //     }

    //     return true;
    // }

    private function get_pdf_files($folder_path)
    {
        $folder_path = rtrim($folder_path, '/') . '/';
        $files = glob($folder_path . '*.{pdf,PDF}', GLOB_BRACE);
        return $files ? $files : [];
    }

    private function get_temp_output_path($file_path)
    {
        $path_info = pathinfo($file_path);
        return $path_info['dirname'] . '/' . 'compressed_temp_' . time() . '_' . uniqid() . '_' . $path_info['basename'];
    }

    private function is_valid_pdf($file_path)
    {
        if (!is_readable($file_path)) {
            return false;
        }

        $handle = @fopen($file_path, 'rb');
        if (!$handle) {
            return false;
        }

        $header = fread($handle, 5);
        fclose($handle);

        return strpos($header, '%PDF-') === 0;
    }

    private function check_ghostscript($gs_path = null)
    {
        if ($gs_path === null) {
            $gs_path = $this->config['ghostscript_path'];
        }

        if (strpos($gs_path, ' ') !== false && substr($gs_path, 0, 1) !== '"') {
            $gs_path = '"' . trim($gs_path, '"') . '"';
        }

        $cmd = $gs_path . ' --version 2>&1';
        $output = [];
        $return_var = null;

        exec($cmd, $output, $return_var);

        return $return_var === 0;
    }

    private function format_bytes($bytes, $precision = 2)
    {
        $units = ['B', 'KB', 'MB', 'GB', 'TB'];

        for ($i = 0; $bytes > 1024 && $i < count($units) - 1; $i++) {
            $bytes /= 1024;
        }

        return round($bytes, $precision) . ' ' . $units[$i];
    }

    private function log_compression($file_path, $original_size, $compressed_size, $savings_percent)
    {
        $log_data = sprintf(
            "[PDF Compression] File: %s | Original: %s | Compressed: %s | Savings: %s%%",
            basename($file_path),
            $this->format_bytes($original_size),
            $this->format_bytes($compressed_size),
            $savings_percent
        );

        log_message('info', $log_data);
    }

    private function return_result($success, $message, $data = [])
    {
        return [
            'success' => $success,
            'message' => $message,
            'data' => $data
        ];
    }

    public function set_config($key, $value = null)
    {
        if (is_array($key)) {
            $this->config = array_merge($this->config, $key);
        } else {
            $this->config[$key] = $value;
        }

        return $this;
    }

    public function get_config($key = null)
    {
        if ($key === null) {
            return $this->config;
        }

        return $this->config[$key] ?? null;
    }
}
