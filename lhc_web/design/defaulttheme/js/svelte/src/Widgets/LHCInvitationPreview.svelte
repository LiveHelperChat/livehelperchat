<svelte:options customElement={{tag: 'lhc-invitation-preview', shadow: 'none'}}/>

<script>
    /** Preview of the mobile HTML of a proactive invitation. Follows the form fields named by `html_field` and `style_field`. */
    import { onMount } from 'svelte';
    import { parseJSON } from '../lib/component.js';
    import { sanitizeHTML } from '../lib/sanitize.js';

    let { html_field, style_field, images = '[]' } = $props();

    let html = $state('');
    let css = $state('');

    onMount(() => {
        const placeholders = parseJSON(images, []);
        const withImages = (text) => placeholders.reduce((result, image) => result.replaceAll(image.id, image.val ?? ''), text);

        const follow = (name, apply) => {
            const field = document.querySelector(`[name="${name}"]`);
            const update = () => apply(withImages(field.value));
            update();
            jQuery(field).on('input change', update);
            return () => jQuery(field).off('input change', update);
        };

        const stop = [
            follow(html_field, (text) => (html = sanitizeHTML(text))),
            follow(style_field, (text) => (css = text))
        ];

        return () => stop.forEach((off) => off());
    });
</script>

<svelte:element this={'style'} textContent={css}></svelte:element>
<div id="lhc-mobile-invitation">{@html html}</div>
