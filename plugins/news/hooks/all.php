<?php

function HookNewsAllMegamenu_admin_link()
{
    global $baseurl, $lang;

    if (checkperm("o")){?>
        <li title="<?php echo escape($lang["news_manage-tooltip"]); ?>">
            <a href="<?php echo $baseurl ?>/plugins/news/pages/news_edit.php">
                <i aria-hidden="true" class="icon-newspaper"></i>
                <span><?php echo escape($lang["news_manage"]); ?></span>
            </a>
        </li>
        <?php
    }
}

/** @return array ResourceBot guides available to the current user from the admin menu. */
function HookNewsAllResourcebot_sequences(): array
{
    if (!checkperm('o')) {
        return [];
    }
    return [
        'manage_news' => [
            'page' => 'news_edit.php',
            'label' => 'news_manage',
            'finish' => 'news_manage-tooltip',
        ],
    ];
}
