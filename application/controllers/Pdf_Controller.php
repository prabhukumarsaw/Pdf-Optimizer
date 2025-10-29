<?php
defined('BASEPATH') OR exit('No direct script access allowed');

class Pdf_controller extends CI_Controller
{
    public function __construct()
    {
        parent::__construct();
        $this->load->library('pdf_compressor');
    }

    public function compress_all_pdfs()
    {
        $folder_path = FCPATH . 'uploads/pdf_folder/';

        $config = [
            'compression_level' => 'ebook',
            'preserve_original' => true,
            'backup_folder' => 'backups',
            'log_compression' => true,
            'ghostscript_path' => '"C:/Program Files (x86)/gs/gs10.06.0/bin/gswin32c.exe"'
        ];

        $result = $this->pdf_compressor->compress_folder($folder_path, $config);

        if ($result['success']) {
            $data = $result['data'];

            echo "<h2>PDF Compression Results</h2>";
            echo "<p><strong>Total Files:</strong> {$data['total_files']}</p>";
            echo "<p><strong>Successfully Compressed:</strong> {$data['compressed']}</p>";
            echo "<p><strong>Failed:</strong> {$data['failed']}</p>";
            echo "<p><strong>Total Original Size:</strong> {$data['total_original_size_formatted']}</p>";
            echo "<p><strong>Total Compressed Size:</strong> {$data['total_compressed_size_formatted']}</p>";
            echo "<p><strong>Total Savings:</strong> {$data['total_savings_formatted']} ({$data['total_savings_percent']}%)</p>";

            echo "<h3>Details:</h3>";
            echo "<table border='1' cellpadding='5' cellspacing='0'>";
            echo "<tr><th>Filename</th><th>Status</th><th>Original Size</th><th>Compressed Size</th><th>Savings</th></tr>";

            foreach ($data['details'] as $filename => $file_result) {
                $status = $file_result['success'] ? 'Success' : 'Failed';
                $style = $file_result['success'] ? 'color: green;' : 'color: red;';

                if ($file_result['success']) {
                    $file_data = $file_result['data'];
                    echo "<tr>";
                    echo "<td>$filename</td>";
                    echo "<td style='$style'>$status</td>";
                    echo "<td>{$file_data['original_size_formatted']}</td>";
                    echo "<td>{$file_data['compressed_size_formatted']}</td>";
                    echo "<td>{$file_data['savings_formatted']} ({$file_data['savings_percent']}%)</td>";
                    echo "</tr>";
                } else {
                    echo "<tr>";
                    echo "<td>$filename</td>";
                    echo "<td style='$style'>$status</td>";
                    echo "<td colspan='3'>{$file_result['message']}</td>";
                    echo "</tr>";
                }
            }

            echo "</table>";
        } else {
            echo "<p style='color: red;'><strong>Error:</strong> {$result['message']}</p>";
        }
    }

    public function compress_single_pdf($filename = null)
    {
        if (!$filename) {
            show_error('Filename is required');
            return;
        }

        $file_path = FCPATH . 'uploads/pdf_folder/' . $filename;

        $config = [
            'compression_level' => 'ebook',
            'preserve_original' => true,
            'backup_folder' => 'backups',
            'ghostscript_path' => '"C:/Program Files (x86)/gs/gs10.06.0/bin/gswin32c.exe"'
        ];

        $result = $this->pdf_compressor->compress_file($file_path, null, $config);

        header('Content-Type: application/json');
        echo json_encode($result, JSON_PRETTY_PRINT);
    }

    public function compress_ajax()
    {
        if (!$this->input->is_ajax_request()) {
            show_404();
            return;
        }

        $folder_path = $this->input->post('folder_path') ?: FCPATH . 'uploads/pdf_folder/';
        $compression_level = $this->input->post('compression_level') ?: 'ebook';
        $preserve_original = $this->input->post('preserve_original') !== '0';

        $config = [
            'compression_level' => $compression_level,
            'preserve_original' => $preserve_original,
            'backup_folder' => 'backups',
            'log_compression' => true,
            'ghostscript_path' => '"C:/Program Files (x86)/gs/gs10.06.0/bin/gswin32c.exe"'
        ];

        $result = $this->pdf_compressor->compress_folder($folder_path, $config);

        header('Content-Type: application/json');
        echo json_encode($result);
    }

    public function restore_from_backup($filename = null)
    {
        if (!$filename) {
            show_error('Filename is required');
            return;
        }

        $backup_folder = FCPATH . 'uploads/pdf_folder/backups/';
        $target_folder = FCPATH . 'uploads/pdf_folder/';

        if (!is_dir($backup_folder)) {
            show_error('Backup folder not found');
            return;
        }

        $backup_files = glob($backup_folder . '*_' . $filename);

        if (empty($backup_files)) {
            show_error('No backup found for this file');
            return;
        }

        rsort($backup_files);
        $latest_backup = $backup_files[0];

        $target_file = $target_folder . $filename;

        if (copy($latest_backup, $target_file)) {
            echo json_encode([
                'success' => true,
                'message' => 'File restored successfully',
                'file' => $filename
            ]);
        } else {
            echo json_encode([
                'success' => false,
                'message' => 'Failed to restore file'
            ]);
        }
    }

    public function get_compression_stats()
    {
        $folder_path = FCPATH . 'uploads/pdf_folder/';
        $backup_folder = $folder_path . 'backups/';

        $pdf_files = glob($folder_path . '*.{pdf,PDF}', GLOB_BRACE);
        $backup_files = is_dir($backup_folder) ? glob($backup_folder . '*.*') : [];

        $total_size = 0;
        foreach ($pdf_files as $file) {
            $total_size += filesize($file);
        }

        $backup_size = 0;
        foreach ($backup_files as $file) {
            $backup_size += filesize($file);
        }

        $stats = [
            'total_pdfs' => count($pdf_files),
            'total_size' => $total_size,
            'total_size_formatted' => $this->format_bytes($total_size),
            'backup_count' => count($backup_files),
            'backup_size' => $backup_size,
            'backup_size_formatted' => $this->format_bytes($backup_size)
        ];

        header('Content-Type: application/json');
        echo json_encode($stats, JSON_PRETTY_PRINT);
    }

    private function format_bytes($bytes, $precision = 2)
    {
        $units = ['B', 'KB', 'MB', 'GB', 'TB'];

        for ($i = 0; $bytes > 1024 && $i < count($units) - 1; $i++) {
            $bytes /= 1024;
        }

        return round($bytes, $precision) . ' ' . $units[$i];
    }
}
