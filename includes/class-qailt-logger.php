<?php
if (!defined('ABSPATH')) exit;

class QAILT_Logger {
    public static function record($data) {
        $repo = new QAILT_Repository();
        $repo->log($data);
    }
}
