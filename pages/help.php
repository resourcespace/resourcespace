<?php
include "../include/boot.php";
include "../include/authenticate.php";

$section = getval("section", "");
$page = getval("page", "");

include "../include/header.php";
$onClick = $help_modal ? 'return ModalLoad(this, true);' : 'return CentralSpaceLoad(this, true);';
$title = $section !== '' ? $section : text($page !== '' ? 'knowledgebase' : 'helpandadvice');
$close = null;
if (getval('modal', '') === 'true') {
    $close = static function () use ($lang): void {
        ?>
        <div class="backtoresults">
            <a href="#" onclick="ModalClose(); return false;" class="closeLink icon-x"
                aria-label="<?php echo escape($lang['close']); ?>" title="<?php echo escape($lang['close']); ?>"></a>
        </div>
        <?php
    };
}
render_user_page_header(
    $title,
    $close,
    $section === '' && $page === '' ? text('introtext') : null,
    formatted_description: true
);
?>
<div class="main-content">
    <?php if ($section === '') { ?>
        <?php if ($page !== '') { ?>
            <iframe id="knowledge_base" title="<?php echo escape($title); ?>"
                src="https://www.resourcespace.com/knowledge-base/<?php echo escape($page); ?>?from_rs=true"
                style="width:100%;height:600px;border:0;"></iframe>
        <?php } ?>

        <div class="VerticalNav">
            <ul>
                <?php
                $sections = get_section_list("help");
                for ($n = 0; $n < count($sections); $n++) {
                    ?>
                    <li>
                        <a
                            onclick="<?php echo $onClick; ?>"
                            href="<?php echo $baseurl_short?>pages/help.php?section=<?php echo urlencode($sections[$n]); ?>"
                        >
                            <?php echo escape($sections[$n]); ?>
                        </a>
                    </li>
                    <?php
                }
                ?>
            </ul>
        </div>
        
        <?php
    } else {
        ?>
        <p><?php echo strip_tags_and_attributes(text($section), ['a'], ['href']); ?></p>
        <p>
            <a onclick="<?php echo $onClick; ?>" href="<?php echo $baseurl_short?>pages/help.php">
                <?php echo LINK_CARET_BACK . escape($lang["backtohelphome"]); ?>
            </a>
        </p>
        <?php
    }
    ?>
</div>

<?php
include "../include/footer.php";
?>
