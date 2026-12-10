<?php
/*
 * Clamav.php
 *
 * A simple PHP class for scanning files using ClamAV.  CodeIgniter friendly of course!
 *
 * Copyright (C) 2017 KISS IT Consulting <http://www.kissitconsulting.com/>
 * Redistribution and use in source and binary forms, with or without
 * modification, are permitted provided that the following conditions
 * are met:
 *
 * 1. Redistributions of source code must retain the above copyright
 *    notice, this list of conditions and the following disclaimer.
 * 2. Redistributions in binary form must reproduce the above
 *    copyright notice, this list of conditions and the following
 *    disclaimer in the documentation and/or other materials
 *    provided with the distribution.
 *
 * THIS SOFTWARE IS PROVIDED BY THE COPYRIGHT HOLDERS AND CONTRIBUTORS
 * "AS IS" AND ANY EXPRESS OR IMPLIED WARRANTIES, INCLUDING, BUT NOT
 * LIMITED TO, THE IMPLIED WARRANTIES OF MERCHANTABILITY AND FITNESS FOR
 * A PARTICULAR PURPOSE ARE DISCLAIMED.  IN NO EVENT SHALL ANY
 * CONTRIBUTORS BE LIABLE FOR ANY DIRECT, INDIRECT, INCIDENTAL, SPECIAL,
 * EXEMPLARY, OR CONSEQUENTIAL DAMAGES (INCLUDING, BUT NOT LIMITED TO,
 * PROCUREMENT OF SUBSTITUTE GOODS OR SERVICES; LOSS OF USE, DATA, OR
 * PROFITS; OR BUSINESS INTERRUPTION) HOWEVER CAUSED AND ON ANY THEORY
 * OF LIABILITY, WHETHER IN CONTRACT, STRICT LIABILITY, OR TORT (INCLUDING
 * NEGLIGENCE OR OTHERWISE) ARISING IN ANY WAY OUT OF THE USE OF THIS
 * SOFTWARE, EVEN IF ADVISED OF THE POSSIBILITY OF SUCH DAMAGE.
*/

class Clamav {
    private $clamd_sock = "/var/run/clamav/clamd.sock";
    private $clamd_sock_len = 20000;
    private $last_error = null;
    private $last_response = null;

    // Your basic constructor.
    // Pass in an array of options to change the default settings.  You probably will only ever need to change the socket
    public function __construct($opts = array()) {
        if (isset($opts['clamd_sock'])) {
            $this->clamd_sock = $opts['clamd_sock'];
        }
        if (isset($opts['clamd_sock_len'])) {
            $this->clamd_sock_len = (int)$opts['clamd_sock_len'];
        }
    }

    public function getLastError() {
        return $this->last_error;
    }

    public function getLastResponse() {
        return $this->last_response;
    }

    public function getSocketPath() {
        return $this->clamd_sock;
    }

    public function getSocketLength() {
        return $this->clamd_sock_len;
    }

    public static function isValidSocketPath($path) {
        if (!is_string($path)) {
            return false;
        }
        $path = trim($path);
        if ($path === '' || strpos($path, "\0") !== false || preg_match('/[\x00-\x1F\x7F]/', $path)) {
            return false;
        }
        if ($path[0] !== '/') {
            return false;
        }
        if (preg_match('#(^|/)\.\.(/|$)#', $path)) {
            return false;
        }
        return basename($path) === 'clamd.sock';
    }

    // Private function to open a connection to the Clamd socket
    private function socket() {
        $this->last_error = null;

        if (!function_exists('socket_create')) {
            $this->last_error = 'PHP sockets extension is not installed or enabled.';
            return false;
        }

        if (!self::isValidSocketPath($this->clamd_sock)) {
            $this->last_error = 'Invalid ClamAV socket path: must be an absolute path ending with clamd.sock.';
            return false;
        }

        $realSock = @realpath($this->clamd_sock);
        if ($realSock === false) {
            $this->last_error = 'ClamAV socket was not found at the configured path.';
            return false;
        }

        if (!self::isValidSocketPath($realSock)) {
            $this->last_error = 'Configured ClamAV socket path resolves to an invalid target.';
            return false;
        }

        if (@filetype($realSock) !== 'socket') {
            $this->last_error = 'Configured ClamAV socket path is not a UNIX socket.';
            return false;
        }

        $socket = @socket_create(AF_UNIX, SOCK_STREAM, 0);
        if ($socket === false) {
            $errCode = socket_last_error();
            $this->last_error = 'Failed to create UNIX socket: ' . socket_strerror($errCode) . ' (errno ' . $errCode . ')';
            return false;
        }

        @socket_set_option($socket, SOL_SOCKET, SO_RCVTIMEO, array('sec' => 10, 'usec' => 0));
        @socket_set_option($socket, SOL_SOCKET, SO_SNDTIMEO, array('sec' => 10, 'usec' => 0));

        if (@socket_connect($socket, $realSock)) {
            return $socket;
        }

        $errCode = socket_last_error($socket);
        $this->last_error = 'Failed to connect to ClamAV socket: ' . socket_strerror($errCode) . ' (errno ' . $errCode . ')';
        @socket_close($socket);
        return false;
    }

    // Function to ping Clamd to make sure its functioning
    public function ping() {
        $ping = $this->send("PING");
        if ($ping === "PONG") {
            return true;
        }
        if ($ping !== false && $this->last_error === null) {
            $this->last_error = 'Unexpected PING response (target socket does not appear to be a ClamAV daemon).';
        }
        return false;
    }

    // Function to query Clamd version string
    public function version() {
        return $this->send("VERSION");
    }

    // Function to scan the passed in file.  Returns true if safe, false otherwise.
    public function scan($file) {
        $this->last_error = null;
        $this->last_response = null;

        if (empty($file) || !file_exists($file)) {
            $this->last_error = 'File does not exist: ' . (string)$file;
            return false;
        }

        $scan = $this->send("SCAN $file");
        if ($scan === false) {
            return false;
        }

        $parts = explode(":", $scan, 2);
        if (isset($parts[1]) && trim($parts[1]) === "OK") {
            return true;
        }

        $this->last_error = $scan;
        return false;
    }

    // Function to send a command to the Clamd socket.  In case you need to send any other commands directly.
    public function send($command) {
        $this->last_error = null;
        $this->last_response = null;

        if (empty($command)) {
            $this->last_error = 'Empty command.';
            return false;
        }

        $socket = $this->socket();
        if ($socket) {
            $sent = @socket_send($socket, $command, strlen($command), 0);
            if ($sent === false) {
                $errCode = socket_last_error($socket);
                $this->last_error = 'Failed to send command to ClamAV socket: ' . socket_strerror($errCode) . ' (errno ' . $errCode . ')';
                @socket_close($socket);
                return false;
            }

            $return = '';
            $received = @socket_recv($socket, $return, $this->clamd_sock_len > 0 ? $this->clamd_sock_len : 20000, 0);
            if ($received === false) {
                $errCode = socket_last_error($socket);
                $this->last_error = 'Failed to read response from ClamAV socket: ' . socket_strerror($errCode) . ' (errno ' . $errCode . ')';
                @socket_close($socket);
                return false;
            }

            @socket_close($socket);
            $trimmed = trim((string)$return);
            $this->last_response = $trimmed;

            if ($trimmed === '') {
                $this->last_error = 'Empty response received from ClamAV daemon.';
                return false;
            }

            return $trimmed;
        }

        return false;
    }
}