<?php $currentUser = erLhcoreClassUser::instance(); ?>
<nav class="navbar navbar-expand-lg border-bottom p-0 ps-1 top-menu-bar-lhc" translate="no">
    <?php include_once(erLhcoreClassDesign::designtpl('pagelayouts/parts/page_head_logo_back_office.tpl.php'));?>

    <?php include_once(erLhcoreClassDesign::designtpl('pagelayouts/parts/page_head_side_control.tpl.php'));?>

    <lhc-status hide_quick_notifications="<?php echo (int)erLhcoreClassModelUserSetting::getSetting('hide_quick_notifications',0) == 1 ? 1 : 0?>"></lhc-status>


    <button class="navbar-toggler btn border-0 btn-outline-secondary pb-2" type="button" data-bs-toggle="collapse" data-bs-target="#navbarNavDropdown" aria-controls="navbarNavDropdown" aria-expanded="false" aria-label="Toggle navigation">
        <span class="material-icons me-0">menu</span>
    </button>

    <div class="collapse navbar-collapse" id="navbarNavDropdown">
        <ul class="navbar-nav ms-auto">

            <?php include_once(erLhcoreClassDesign::designtpl('pagelayouts/parts/top_menu_multiinclude.tpl.php'));?>

            <browser-notification></browser-notification>
            <audio-checker></audio-checker>

            <?php if ($currentUser->hasAccessTo('lhchat','use') && $currentUser->hasAccessTo('lhuser','changeonlinestatus'))  : ?>
                    <li class="list-inline-item nav-item dropstart">
                        <change-online-status enable_shortcut="true"></change-online-status>
                    </li>
            <?php endif; ?>
            
            <?php include_once(erLhcoreClassDesign::designtpl('pagelayouts/parts/user_box.tpl.php'));?>

        </ul>
    </div>

</nav>