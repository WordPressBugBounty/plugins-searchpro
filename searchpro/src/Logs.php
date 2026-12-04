<?php

namespace BerqWP;

if (!defined('ABSPATH')) exit;

class Logs {
    private $logFile;
    private $logDir;
    private $maxSize = 1048576 * 20;
    const MAX_BACKUPS = 2;
    public static $instance = null;

    public function __construct() {
        $this->logDir = rtrim(optifer_cache, '/') . '/logs/';
        if (!file_exists($this->logDir)) {
            mkdir($this->logDir, 0755, true);
        }

        // A .php file, so it can't be opened from a browser (see Configs::GUARD)
        $this->logFile = $this->logDir . 'berqwp.log.php';
        Configs::protect_folder($this->logDir);

        // Logs from before could be opened from a browser
        foreach (glob($this->logDir . '*.log') ?: [] as $old) {
            @unlink($old);
        }
    }

    static function getInstance() {

        if (self::$instance === null) {
            $instance = new self();
            self::$instance = $instance;
            return $instance;
        }

        return self::$instance;
    }

    private function checkLogSize() {
        if (file_exists($this->logFile) && filesize($this->logFile) >= $this->maxSize) {
            $backup = $this->logDir . 'berqwp_' . date('Ymd_His') . '.log.php';
            rename($this->logFile, $backup);

            // Only the newest backups are kept. The date in the name sorts them oldest first.
            $backups = glob($this->logDir . 'berqwp_*.log.php') ?: [];
            sort($backups);
            foreach (array_slice($backups, 0, -self::MAX_BACKUPS) as $old) {
                @unlink($old);
            }
        }
    }

    public function log($message, $status = 'INFO') {
        $this->checkLogSize();
        $timestamp = date('Y-m-d H:i:s');
        $logEntry = "[$timestamp][$status]: $message" . PHP_EOL;

        if (!file_exists($this->logFile)) {
            Configs::write_private($this->logFile, '');
        }

        file_put_contents($this->logFile, $logEntry, FILE_APPEND);
    }

    public function info($message) {
        $this->log($message, 'INFO');
    }

    public function warning($message) {
        $this->log($message, 'WARNING');
    }

    public function error($message) {
        $this->log($message, 'ERROR');
    }
}

