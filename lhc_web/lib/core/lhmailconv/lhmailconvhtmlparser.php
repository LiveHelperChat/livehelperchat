<?php

const RCUBE_CHARSET = 'UTF-8';

include 'lib/core/lhmailconv/html_parsers/rcube_func.php';

class erLhcoreClassMailconvHTMLParser {

    public static function getHTMLPreview($body) {

        $safe_mode = true;
        $part_no = 1;
        $container_id = 1;
        $container_attrib = 1;

        $body_args = array(
            'safe'         => $safe_mode,
            'plain'        => false,
            'css_prefix'   => 'v' . $part_no,
            'body_class'   => 'rcmBody',
            'container_id'     => $container_id,
            'container_attrib' => $container_attrib,
            'inline_html' => true,
            'css_prefix' => 'lhc-mail-',

            // Allow to show style or not
            'rcmail_washtml_callback' => false,

            // Do not show forms
            'skip_washer_form_callback' => false
        );

        $part = new stdClass();
        $part->ctype_secondary = 'html';
        $part->mime_id = 1;
        $part->replaces = [];

        // Parse the part content for display
        $body = rcmail_print_body($body, $part, $body_args);

        $body = str_replace(['<!-- html ignored -->','<!-- head ignored -->','<!-- meta ignored -->'],'',$body);

        return $body;
    }

    /**
     * Wraps an already washed mail body for pages where it is printed directly in the page (mail print views).
     *
     * Mail must not be able to cover or restyle the rest of the page, e.g. sender address printed above it.
     *
     * @param string $body HTML returned by getHTMLPreview() (body_front attribute)
     *
     * @return string
     */
    public static function getIsolatedHTML($body) {

        // Browser merges attributes of a nested <body> to the <body> of the page
        $body = preg_replace('/<(\/?)body(?=[\s>\/])/i', '<$1div', (string)$body);

        // <article> is never returned by the washer, so mail can not close it. <div> can be closed, e.g. by
        // <select><div><input></div></select>. Box grows with its content, otherwise wide mails would be cut.
        // Styles are inline so they do not depend on the theme or generated static CSS.
        return '<article style="display:block;position:relative;contain:paint;width:fit-content;min-width:100%">' . $body . '</article>';
    }

}