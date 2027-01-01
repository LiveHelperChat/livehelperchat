<?php
/**
 * Holds back the submit of a form until its Svelte component has rendered the fields.
 * Component removes the attribute `data-lhc-loading` once it is ready.
 *
 * Include it anywhere inside the form.
 */
?>
<script>
    (function(form) {
        form && form.addEventListener('submit', function(e) {
            if (form.querySelector('[data-lhc-loading]') !== null && !(e.submitter && /^Cancel/.test(e.submitter.name))) {
                e.preventDefault();
            }
        });
    })(document.currentScript.closest('form'));
</script>
