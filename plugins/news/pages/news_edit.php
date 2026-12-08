<?php
/**
 * Manage news items (under Team Center)
 * 
  */

include __DIR__."/../../../include/boot.php";

include __DIR__."/../../../include/authenticate.php";if (!checkperm("o")) {exit ("Permission denied.");}
include_once __DIR__."/../inc/news_functions.php";
global $baseurl;

$offset=getval("offset",0,true);
if (array_key_exists("findtext",$_POST)) {$offset=0;} # reset page counter when posting
$findtext=getval("findtext","");

$delete=getval("delete","");
if ($delete!="" && enforcePostRequest(false))
    {
    # Delete news
    delete_news($delete);
    }

if (getval("create","")!="")
    {
    redirect("plugins/news/pages/news_content_edit.php?ref=new");
    }

include __DIR__."/../../../include/header.php";

$list_url = $baseurl_short . 'plugins/news/pages/news_edit.php';
render_admin_page_header(
    $lang['news_manage'],
    [
        ['title' => $lang['teamcentre'], 'href' => $baseurl_short . 'pages/team/team_home.php'],
        ['title' => $lang['news_manage']],
    ],
    static function () use ($lang, $findtext, $list_url): void {
        ?>
        <form method="post" id="SearchSystemPages" class="admin-header-search" action="<?php echo escape($list_url); ?>">
            <?php generateFormToken('news_search'); ?>
            <input type="text" role="searchbox" name="findtext" id="findtext" maxlength="100"
                value="<?php echo escape($findtext); ?>" aria-label="<?php echo escape($lang['news_search']); ?>"
                placeholder="<?php echo escape($lang['searchbytext']); ?>">
            <input type="submit" value="<?php echo escape($lang['searchbutton']); ?>">
            <?php if ($findtext !== '') { ?>
                <input type="button" value="<?php echo escape($lang['clearbutton']); ?>"
                    onclick="this.form.elements.findtext.value = ''; this.form.requestSubmit();">
            <?php } ?>
        </form>
        <?php
    },
    $lang['news_intro']
);

$news=get_news("","",$findtext);

# pager
$per_page = $default_perpage_list;
$results=count($news);
$offset = clamp_list_offset((int) $offset, (int) $per_page, $results);
$totalpages=ceil($results/$per_page);
$curpage=floor($offset/$per_page)+1;
$url = generateURL($list_url, ['findtext' => $findtext, 'offset' => $offset]);
?>
<div class="main-content">
    <p>
        <a href="<?php echo escape(generateURL(
            $baseurl_short . 'plugins/news/pages/news_content_edit.php',
            ['ref' => 'new']
        )); ?>">
            <?php echo LINK_PLUS_CIRCLE . escape($lang['news_add']); ?>
        </a>
    </p>

<?php if ($news === []) { ?>
    <p><?php echo escape($lang['no_results_found']); ?></p>
<?php } else { ?>
<div class="TopInpageNav"><?php pager();    ?></div>


<form method="post" id="newsform" action="<?php echo escape($list_url); ?>">
    <?php generateFormToken("newsform"); ?>
<input type=hidden name="delete" id="newsdelete" value="">


<div class="Listview">
<table class="ListviewStyle">
<tr class="ListviewTitleStyle">
<th><?php echo escape($lang["date"]); ?></th>
<th><?php echo escape($lang["news_headline"]); ?></th>
<th><?php echo escape($lang["news_body"]); ?></th>
<th><div class="ListTools"><?php echo escape($lang["tools"]); ?></div></th>
</tr>

<?php
for ($n=$offset;(($n<count($news)) && ($n<($offset+$per_page)));$n++)
    {
    ?>
    <tr>
    <td><div class="ListTitle"><?php echo escape($news[$n]["date"]);?></div></td>
    
    <td><div class="ListTitle"><?php echo "<a href=\"" . $baseurl . "/plugins/news/pages/news.php?ref=" . $news[$n]["ref"] . "\">" . escape($news[$n]["title"]);?></a></div></td>
    
    <td><?php echo escape(tidy_trim($news[$n]["body"],100)) ?></td>
    
    <td>
    <div class="ListTools">
        <a href="<?php echo escape(generateURL(
            $baseurl_short . 'plugins/news/pages/news_content_edit.php',
            ['ref' => $news[$n]['ref'], 'offset' => $offset, 'findtext' => $findtext, 'backurl' => $url]
        )); ?>"><?php echo LINK_CARET . escape($lang['action-edit']); ?></a>
        <a href="#" onclick="if (confirm('<?php echo escape($lang["confirm-deletion"]); ?>')) {document.getElementById('newsdelete').value='<?php echo $news[$n]["ref"]; ?>';document.getElementById('newsform').submit();} return false;"><?php echo LINK_CARET . $lang["action-delete"]; ?></a>
        </div>
    </td>
    </tr>
    <?php
    }
?>

</table>
</div>
<div class="BottomInpageNav"><?php pager(true); ?></div>
</form>
<?php } ?>
</div>

<?php

include __DIR__."/../../../include/footer.php";
