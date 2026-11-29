<?php
if (!defined('ABSPATH')) {
    exit;
}

/**
 * Shared value helpers for the Spin Wheel, Scratch Card and Countdown Pro elements.
 * Every value that reaches the markup passes through one of these, so settings stay structured data
 * (hex colours, whitelisted choices, bounded numbers) and never free-form CSS.
 */
class ZapPopPop_Pro_Gamify {

    public static function hex($v, $def) {
        $v = is_string($v) ? trim($v) : '';
        return preg_match('/^#[0-9a-fA-F]{3,8}$/', $v) ? $v : $def;
    }

    public static function int($el, $key, $def, $min, $max) {
        if (!isset($el[$key]) || $el[$key] === '' || !is_numeric($el[$key])) {
            return $def;
        }
        return max($min, min($max, (int) round((float) $el[$key])));
    }

    public static function flag($el, $key, $def) {
        if (!isset($el[$key])) {
            return $def;
        }
        $v = $el[$key];
        return !empty($v) && $v !== 'false' && $v !== '0';
    }

    public static function text($el, $key, $def = '') {
        return (isset($el[$key]) && !is_array($el[$key]) && trim((string) $el[$key]) !== '') ? trim((string) $el[$key]) : $def;
    }

    public static function choice($el, $key, array $allowed, $def) {
        $v = isset($el[$key]) && !is_array($el[$key]) ? (string) $el[$key] : '';
        return in_array($v, $allowed, true) ? $v : $def;
    }

    /** "A, B | 30, C" or one per line -> array of array(label, weight). Weight is optional (default 1). */
    public static function slices($raw) {
        $out = array();
        foreach (preg_split('/[\r\n,]+/', (string) $raw) as $part) {
            $part = trim($part);
            if ($part === '') {
                continue;
            }
            $w = 1;
            if (strpos($part, '|') !== false) {
                $bits = explode('|', $part, 2);
                $part = trim($bits[0]);
                $w    = is_numeric(trim($bits[1])) ? max(0, (float) trim($bits[1])) : 1;
            }
            if ($part !== '') {
                $out[] = array($part, $w);
            }
        }
        return array_slice($out, 0, 12);
    }

    /** Comma separated hex list -> array of valid hex colours. */
    public static function colors($raw) {
        $out = array();
        foreach (preg_split('/[\s,]+/', (string) $raw) as $c) {
            if (preg_match('/^#[0-9a-fA-F]{3,8}$/', $c)) {
                $out[] = $c;
            }
        }
        return array_slice($out, 0, 12);
    }
}
