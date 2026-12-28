<?php

namespace LiveHelperChat\Helpers;

/**
 * Removes API keys, tokens, passwords and other credentials from text before it is logged.
 *
 * Values are detected by
 *  - the name they are stored under (api_key=..., "password": "...", [token] => ..., X-Api-Key: ...)
 *  - their own format (sk-..., AKIA..., JWT, etc.), whatever the name is
 *
 * JSON stays valid after masking, because lhaudit/copycurl decodes logged messages.
 */
class LogSanitizer
{
    const MASK = '***';

    /**
     * Names holding a secret. They are matched as a suffix, so smtp_password or x-api-key are covered also.
     */
    public static $secretNames = [
        'api[_-]?key(?:_key)?',
        '(?:access|secret|private|auth|subscription|account|encryption)[_-]?key',
        'secret',
        'password',
        'passwd',
        '(?<![a-z])(?:pwd|pass)',
        '(?:access|refresh|auth|bearer|id|api|bot|page|verify|session|security|private)[_-]?token',
        '[_-]token',
        'auth_bearer',
        'authorization',
    ];

    /**
     * Too generic to be used in a free text, e.g. "Unexpected token: foo".
     * Matched only where it is clearly a parameter or a property name.
     */
    public static $secretNamesStructured = [
        '(?<![a-z])token',
    ];

    /**
     * Matched only as a URL argument, e.g. ?key=...
     */
    public static $secretNamesUrl = [
        'key',
        'sig',
        'signature',
        'x-amz-signature',
        'x-amz-credential',
    ];

    /**
     * Credentials recognisable by their own format. Extensions can append their own patterns.
     */
    public static $secretFormats = [
        'sk-[\w-]{20,}',                                // OpenAI, Anthropic, OpenRouter
        '[srp]k_(?:live|test)_[A-Za-z0-9]{16,}',        // Stripe
        'gh[pousr]_[A-Za-z0-9]{36,}',                   // GitHub
        'github_pat_\w{40,}',
        'glpat-[\w-]{20,}',                             // GitLab
        'xox[abeoprs]-[\w-]{10,}',                      // Slack
        '(?:AKIA|ASIA)[A-Z0-9]{16}(?![A-Za-z0-9])',     // AWS
        'AIza[\w-]{35}',                                // Google
        'SG\.[\w-]{16,}\.[\w-]{16,}',                   // SendGrid
        'hf_[A-Za-z0-9]{30,}',                          // Hugging Face
        'eyJ[\w-]{10,}\.eyJ[\w-]{10,}\.[\w-]*',         // JWT
    ];

    private static $rules = null;
    private static $rulesHash = null;

    /**
     * @param mixed $text Anything except a string is returned untouched
     * @return mixed
     */
    public static function sanitize($text)
    {
        if (!is_string($text) || $text === '') {
            return $text;
        }

        foreach (self::getRules() as $pattern => $replacement) {
            $result = preg_replace($pattern, $replacement, $text);

            if ($result === null) {
                // Never store a text we were not able to check
                return '[log record removed, sanitizing failed: ' . preg_last_error_msg() . ']';
            }

            $text = $result;
        }

        return $text;
    }

    private static function getRules()
    {
        $hash = md5(serialize([self::$secretNames, self::$secretNamesStructured, self::$secretNamesUrl, self::$secretFormats]));

        if (self::$rules !== null && self::$rulesHash === $hash) {
            return self::$rules;
        }

        $names = '(?:' . implode('|', self::$secretNames) . ')';
        $namesStructured = '(?:' . implode('|', array_merge(self::$secretNames, self::$secretNamesStructured)) . ')';
        $namesUrl = '(?:' . implode('|', self::$secretNamesUrl) . ')';
        $formats = implode('|', self::$secretFormats);

        // JSON / var_export / serialize() separator between a name and a value.
        // Third one is for {"key":"api_key","value":"..."} pairs, used by Rest API configuration.
        $separator = '(?:\s*+(?::|=>)\s*+|;s:\d++:|\s*+,\s*+\g{quote}value\g{quote}\s*+:\s*+)';

        // Unquoted value. Slash can be escaped by json_encode.
        $value = '(?:[^\s&"\'<>\\\\,;\])}]|\\\\\/)++';

        self::$rules = [
            // -----BEGIN PRIVATE KEY----- ...
            '/(-----BEGIN [A-Z ]*?PRIVATE KEY-----)(?:[^-"\']++|-(?!----END))*+(?:-----END [A-Z ]*?PRIVATE KEY-----)?/' => '${1}' . self::MASK,

            // "api_key": "value"
            '/(' . $namesStructured . '(?<quote>["\'])' . $separator . '\g{quote})(?:[^"\'\\\\]++|\\\\.|(?!\g{quote})["\'])++/is' => '${1}' . self::MASK,

            // \"api_key\": \"value\", JSON encoded within another JSON, any depth
            '/(' . $namesStructured . '(?<quote>\\\\++["\'])' . $separator . '\g{quote})(?:[^"\'\\\\]++|(?!\g{quote})\\\\*+["\']|\\\\++(?!["\']))++/is' => '${1}' . self::MASK,

            // [api_key] => value, print_r
            '/(' . $namesStructured . '(?::[^\]\r\n]*+)?\] => )(?!Array\s*?$|[\w\\\\]+ Object\s*?$)[^\r\n]++/im' => '${1}' . self::MASK,

            // api_key=value, auth[api_key]=value
            '/(' . $namesStructured . '(?:\]|%5D)*+=)' . $value . '/i' => '${1}' . self::MASK,

            // ?key=value
            '/((?:[?&]|&amp;|\\\\u0026)' . $namesUrl . '=)' . $value . '/i' => '${1}' . self::MASK,

            // Authorization: Bearer value, X-Api-Key: value. MySQL reports "(using password: YES)", that is not a secret.
            '/(' . $names . ':[ \t]*+(?:(?:Bearer|Basic|Token|Digest|ApiKey|Key|NTLM|Negotiate|Bot)[ \t]++)?+)(?!(?:YES|NO)\b)' . $value . '/i' => '${1}' . self::MASK,

            // Bearer value, without a header name
            '/\b((?:Bearer|Basic)[ \t]++)(?:[\w.~+\/=-]|\\\\\/){16,}+/i' => '${1}' . self::MASK,

            // https://user:password@host
            '/(:(?:\/|\\\\\/){2}[^\s:@\/"\'\\\\]{0,256}+:)[^\s@\/"\'\\\\]++(?=@)/' => '${1}' . self::MASK,

            // https://api.telegram.org/bot<id>:<token>/
            '/(bot\d{6,12}:)[\w-]{30,}+/' => '${1}' . self::MASK,

            // Known formats. A letter before can be a part of the escaped new line.
            '/(?:(?<![A-Za-z0-9])|(?<=\\\\[nrt]))(?:' . $formats . ')/' => self::MASK,
        ];

        self::$rulesHash = $hash;

        return self::$rules;
    }
}
