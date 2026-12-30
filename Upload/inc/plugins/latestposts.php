<?php
/**
 * Latest Posts sidebar for MyBB 1.8
 *
 * Shows the most recently active threads in a sidebar on the forum index.
 *
 * Author:  DanielM
 * Website: https://danielmitrov.com/
 */

// Disallow direct access to this file for security reasons
if(!defined('IN_MYBB'))
{
	die('Direct initialization of this file is not allowed.');
}

$plugins->add_hook('global_start', 'latestposts_cache_templates');
$plugins->add_hook('index_end', 'latestposts_index');
$plugins->add_hook('misc_start', 'latestposts_mark_read');

function latestposts_info()
{
	global $lang;
	$lang->load('latestposts');

	return array(
		'name'          => $lang->plugname,
		'description'   => $lang->plugdesc,
		'website'       => 'https://danielmitrov.com/',
		'author'        => 'DanielM',
		'authorsite'    => 'https://danielmitrov.com/',
		'version'       => '6.1.0',
		'codename'      => 'latestposts',
		'compatibility' => '18*'
	);
}

/* ---------- Installation ---------- */

function latestposts_is_installed()
{
	global $db;

	$query = $db->simple_select('settinggroups', 'gid', "name='latestposts'");

	return (bool)$db->fetch_field($query, 'gid');
}

function latestposts_install()
{
	latestposts_sync_settings();
}

/**
 * Everything here is safe to repeat, so re-activating the plugin is also how it
 * is upgraded, and how an installation that stopped half way is repaired.
 *
 * There is no _deactivate(): the sidebar is added by a hook and not by editing
 * the index template, so it disappears as soon as the plugin is inactive.
 */
function latestposts_activate()
{
	latestposts_remove_legacy_templates();
	latestposts_sync_settings();
	latestposts_sync_templates();
	latestposts_sync_stylesheet();
}

function latestposts_uninstall()
{
	global $db, $cache;

	latestposts_remove_legacy_templates();
	$cache->delete('latestposts');

	$query = $db->simple_select('settinggroups', 'gid', "name='latestposts'");
	while($gid = (int)$db->fetch_field($query, 'gid'))
	{
		$db->delete_query('settings', "gid='{$gid}'");
	}
	$db->delete_query('settinggroups', "name='latestposts'");
	rebuild_settings();

	$db->delete_query('templategroups', "prefix='latestposts'");
	$db->delete_query('templates', "title IN ('".implode("','", array_keys(latestposts_templates()))."')");

	$db->delete_query('themestylesheets', "name='latestposts.css'");
	$query = $db->simple_select('themes', 'tid');
	while($tid = (int)$db->fetch_field($query, 'tid'))
	{
		foreach(array("theme{$tid}/", "{$tid}_") as $prefix)
		{
			@unlink(MYBB_ROOT."cache/themes/{$prefix}latestposts.css");
			@unlink(MYBB_ROOT."cache/themes/{$prefix}latestposts.min.css");
		}
	}
	require_once MYBB_ADMIN_DIR.'inc/functions_themes.php';
	update_theme_stylesheet_list(1, false, true);
}

/**
 * Creates the settings, or refreshes their texts and keeps the saved values.
 */
function latestposts_sync_settings()
{
	global $db, $lang;
	$lang->load('latestposts');

	$query = $db->simple_select('settinggroups', 'gid', "name='latestposts'");
	$gid = (int)$db->fetch_field($query, 'gid');
	if(!$gid)
	{
		$gid = (int)$db->insert_query('settinggroups', array(
			'name'        => 'latestposts',
			'title'       => $db->escape_string($lang->settings_name),
			'description' => '',
			'disporder'   => 1,
			'isdefault'   => 0
		));
	}

	$settings = array(
		'latestposts_threadcount' => array(
			'title'       => $lang->num_posts_to_show,
			'description' => '',
			'optionscode' => "numeric\nmin=1\nmax=100",
			'value'       => '8'
		),
		'latestposts_forumskip' => array(
			'title'       => $lang->forums_to_skip,
			'description' => $lang->forums_to_skip_desc,
			'optionscode' => 'forumselect',
			'value'       => ''
		),
		'latestposts_hideusers' => array(
			'title'       => $lang->latestposts_hideusers,
			'description' => $lang->latestposts_hideusers_desc,
			'optionscode' => 'text',
			'value'       => ''
		),
		'latestposts_hidegroups' => array(
			'title'       => $lang->latestposts_hidegroups,
			'description' => $lang->latestposts_hidegroups_desc,
			'optionscode' => 'groupselect',
			'value'       => ''
		),
		'latestposts_showtabs' => array(
			'title'       => $lang->latestposts_showtabs,
			'description' => $lang->latestposts_showtabs_desc,
			'optionscode' => 'yesno',
			'value'       => '1'
		),
		'latestposts_hotreplies' => array(
			'title'       => $lang->latestposts_hotreplies,
			'description' => $lang->latestposts_hotreplies_desc,
			'optionscode' => "numeric\nmin=0",
			'value'       => '5'
		),
		'latestposts_shownew' => array(
			'title'       => $lang->latestposts_shownew,
			'description' => '',
			'optionscode' => 'yesno',
			'value'       => '1'
		),
		'latestposts_showpreview' => array(
			'title'       => $lang->latestposts_showpreview,
			'description' => $lang->latestposts_showpreview_desc,
			'optionscode' => 'yesno',
			'value'       => '1'
		),
		'latestposts_showprefix' => array(
			'title'       => $lang->latestposts_showprefix,
			'description' => '',
			'optionscode' => 'yesno',
			'value'       => '1'
		),
		'latestposts_showtime' => array(
			'title'       => $lang->latestposts_showtime,
			'description' => '',
			'optionscode' => 'yesno',
			'value'       => '1'
		),
		'latestposts_showforum' => array(
			'title'       => $lang->latestposts_showforum,
			'description' => $lang->latestposts_showforum_desc,
			'optionscode' => 'yesno',
			'value'       => '1'
		),
		'latestposts_showavatar' => array(
			'title'       => $lang->latestposts_showavatar,
			'description' => '',
			'optionscode' => 'yesno',
			'value'       => '1'
		),
		'latestposts_rightorleft' => array(
			'title'       => $lang->rightorleft,
			'description' => '',
			'optionscode' => "select\nright={$lang->latestposts_right}\nleft={$lang->latestposts_left}",
			'value'       => 'right'
		)
	);

	$disporder = 0;
	foreach($settings as $name => $setting)
	{
		$setting = array_map(array($db, 'escape_string'), $setting);
		$setting['disporder'] = ++$disporder;
		$setting['gid'] = $gid;

		$query = $db->simple_select('settings', 'sid, value', "name='{$name}'");
		if($existing = $db->fetch_array($query))
		{
			// Up to 5.1.1 the side was saved with tabs around it
			$setting['value'] = $db->escape_string(trim($existing['value']));
			$sid = (int)$existing['sid'];
			$db->update_query('settings', $setting, "sid='{$sid}'");
		}
		else
		{
			$setting['name'] = $name;
			$db->insert_query('settings', $setting);
		}
	}

	rebuild_settings();
}

/**
 * Stores the default templates as master templates. Copies that were customised
 * for a template set are separate rows, and are left alone.
 */
function latestposts_sync_templates()
{
	global $db;

	$query = $db->simple_select('templategroups', 'gid', "prefix='latestposts'");
	if(!$db->fetch_field($query, 'gid'))
	{
		$db->insert_query('templategroups', array(
			'prefix'    => 'latestposts',
			'title'     => 'Latest Posts',
			'isdefault' => 0
		));
	}

	$templates = latestposts_templates();
	$db->delete_query('templates', "sid='-2' AND title IN ('".implode("','", array_keys($templates))."')");

	foreach($templates as $title => $template)
	{
		$db->insert_query('templates', array(
			'title'    => $title,
			'template' => $db->escape_string($template),
			'sid'      => -2,
			'version'  => '1800',
			'status'   => '',
			'dateline' => TIME_NOW
		));
	}
}

/**
 * Adds the stylesheet to the master theme, so that every theme inherits it.
 */
function latestposts_sync_stylesheet()
{
	global $db;
	require_once MYBB_ADMIN_DIR.'inc/functions_themes.php';

	$css = latestposts_css();

	$db->delete_query('themestylesheets', "name='latestposts.css' AND tid='1'");
	$sid = (int)$db->insert_query('themestylesheets', array(
		'name'         => 'latestposts.css',
		'tid'          => 1,
		'attachedto'   => 'index.php',
		'stylesheet'   => $db->escape_string($css),
		'cachefile'    => 'latestposts.css',
		'lastmodified' => TIME_NOW
	));

	// When the cache folder is not writable, MyBB serves it from the database
	if(!cache_stylesheet(1, 'latestposts.css', $css))
	{
		$db->update_query('themestylesheets', array('cachefile' => "css.php?stylesheet={$sid}"), "sid='{$sid}'", 1);
	}

	update_theme_stylesheet_list(1, false, true);
}

/**
 * Removes what versions up to 5.1.1 added to the templates.
 */
function latestposts_remove_legacy_templates()
{
	global $db;
	require_once MYBB_ROOT.'inc/adminfunctions_templates.php';

	find_replace_templatesets(
		'index',
		'#<div style="float:\{\$left\};\s*width:\s*74%;">\{\$forums\}</div>\s*<div style="float:\{\$right\};\s*width:\s*25%;">\{\$sidebar\}</div>#i',
		'{$forums}',
		0
	);

	$db->delete_query('templates', "sid='-1' AND title='index_sidebar' AND template LIKE '%{\$postslist}%'");
	$db->delete_query('templates', "sid='-1' AND title='index_sidebar_post' AND template LIKE '%{\$lastposterlink}%'");
}

function latestposts_templates()
{
	return array(
		'latestposts_layout' => '<div class="latestposts_layout latestposts_{$side}">
	<div class="latestposts_forums">{$forums}</div>
	<div class="latestposts_sidebar">{$sidebar}</div>
</div>',

		'latestposts_sidebar' => '<table border="0" cellspacing="{$theme[\'borderwidth\']}" cellpadding="{$theme[\'tablespace\']}" class="tborder latestposts_table">
	<thead>
		<tr>
			<td class="thead{$collapsed_thead}">
				<div class="expcolimage"><img src="{$theme[\'imgdir\']}/collapse{$collapsed_img}.png" id="latestposts_img" class="expander" alt="{$expaltext}" title="{$expaltext}" /></div>
				<div><strong>{$lang->latest_posts_title}</strong></div>
			</td>
		</tr>
	</thead>
	<tbody style="{$collapsed_style}" id="latestposts_e">
		{$tabs}
		{$newposts}
		{$unanswered}
		{$hot}
		{$posts}
		{$footer}
	</tbody>
</table>
<script type="text/javascript" src="{$mybb->asset_url}/jscripts/latestposts.js?ver=6100"></script>',

		'latestposts_tabs' => '<tr class="latestposts_tabs">
	<td class="tcat" role="tablist">
		<a href="#latestposts_e" role="tab" aria-selected="true" data-tab="latest">{$lang->latestposts_tab_latest}</a><a href="#latestposts_e" role="tab" aria-selected="false" data-tab="unanswered">{$lang->latestposts_tab_unanswered}</a>{$hottab}
	</td>
</tr>',

		'latestposts_tabs_hot' => '<a href="#latestposts_e" role="tab" aria-selected="false" data-tab="hot">{$lang->latestposts_tab_hot}</a>',

		'latestposts_new' => '<tr class="latestposts_new">
	<td class="pm_alert"><a href="search.php?action=getnew">{$newtext}</a></td>
</tr>',

		'latestposts_post' => '<tr class="latestposts_row" data-tab="{$tab}"{$hidden}>
	<td class="{$altbg} latestposts_post {$status}" data-tid="{$thread[\'tid\']}">
		<div class="latestposts_item">
			{$avatar}
			<div class="latestposts_text">
				<a href="{$postlink}" class="latestposts_subject" title="{$linktitle}">{$mark}{$prefix}<bdi>{$subject}</bdi></a>
				<div class="latestposts_meta"><span class="latestposts_details">{$details}</span>{$posttime}</div>
			</div>
		</div>
		{$card}
	</td>
</tr>',

		'latestposts_post_avatar' => '<span class="latestposts_avatar"><img src="{$useravatar[\'image\']}" alt="" width="36" height="36" loading="lazy" /></span>',

		'latestposts_card' => '<div class="latestposts_card" hidden="hidden">
	<div class="latestposts_card_head">
		{$avatar}
		<div>{$lastposterlink}<br /><span class="smalltext">{$cardinfo}</span></div>
	</div>
	<div class="latestposts_card_text" dir="auto">{$preview}</div>
	<div class="latestposts_card_foot trow2 smalltext">
		<span class="latestposts_people">{$people}<span>{$replies}</span></span>
		{$markread}
	</div>
</div>',

		'latestposts_empty' => '<tr class="latestposts_row" data-tab="{$tab}"{$hidden}>
	<td class="trow1 latestposts_nothing smalltext">{$lang->latestposts_nothing}</td>
</tr>',

		'latestposts_footer' => '<tr class="latestposts_footer">
	<td class="tfoot smalltext"><div>{$footerlinks}</div></td>
</tr>'
	);
}

function latestposts_css()
{
	return '.latestposts_layout {
	display: flex;
	align-items: flex-start;
	gap: 1%;
	--latestposts-hover: rgba(255, 255, 255, 0.65);
	--latestposts-ring: #f3f3f3;
	--latestposts-hot: #f26a1b;
}

/* The side is a physical one, so right-to-left languages need the reverse. */
.latestposts_left,
[dir="rtl"] .latestposts_right {
	flex-direction: row-reverse;
}

[dir="rtl"] .latestposts_left {
	flex-direction: row;
}

.latestposts_forums {
	flex: 1 1 0;
	min-width: 0;
}

.latestposts_sidebar {
	position: relative;
	flex: 0 0 25%;
	min-width: 0;
	margin-bottom: 1em;
}

.latestposts_table {
	table-layout: fixed;
}

.latestposts_table [hidden] {
	display: none;
}

/* Tabs, shown by the script */
.latestposts_tabs {
	display: none;
}

.latestposts_js .latestposts_tabs {
	display: table-row;
}

.latestposts_tabs td {
	padding: 0 4px;
	white-space: nowrap;
	overflow: hidden;
}

.latestposts_tabs a:link,
.latestposts_tabs a:visited,
.latestposts_tabs a:hover {
	display: inline-block;
	padding: 6px 7px 5px;
	border-bottom: 2px solid transparent;
	text-decoration: none;
	opacity: 0.75;
}

.latestposts_tabs a:hover,
.latestposts_tabs a[aria-selected="true"] {
	opacity: 1;
}

.latestposts_tabs a[aria-selected="true"] {
	border-bottom-color: currentColor;
	font-weight: bold;
}

.latestposts_new td {
	padding: 6px;
	border-width: 0 0 1px;
	border-radius: 0;
}

/* Rows */
.latestposts_post {
	padding: 9px 9px 8px;
}

.latestposts_post:hover,
.latestposts_post.latestposts_active {
	box-shadow: inset 0 0 0 200px var(--latestposts-hover);
}

.latestposts_item {
	position: relative;
	display: flex;
	gap: 10px;
}

.latestposts_text {
	flex: 1;
	min-width: 0;
}

.latestposts_subject {
	display: -webkit-box;
	-webkit-box-orient: vertical;
	-webkit-line-clamp: 2;
	overflow: hidden;
	overflow-wrap: anywhere;
	line-height: 1.32;
}

/* The whole row opens the thread */
.latestposts_subject::after {
	content: "";
	position: absolute;
	top: -9px;
	right: -9px;
	bottom: -8px;
	left: -9px;
}

.latestposts_unread .latestposts_subject {
	font-weight: bold;
}

.latestposts_meta {
	display: flex;
	justify-content: space-between;
	gap: 8px;
	margin-top: 3px;
	font-size: 11px;
}

.latestposts_details {
	overflow: hidden;
	text-overflow: ellipsis;
	white-space: nowrap;
}

.latestposts_details a {
	position: relative;
	z-index: 1;
}

.latestposts_time {
	flex: none;
	opacity: 0.75;
}

.latestposts_prefix {
	margin-inline-end: 5px;
	padding: 1px 5px;
	border-radius: 3px;
	background: rgba(128, 128, 128, 0.18);
	font-size: 10px;
	font-weight: bold;
	vertical-align: 1px;
}

/* Avatars, and the marks on their corner or before the title */
.latestposts_avatar {
	flex: none;
	width: 36px;
	height: 36px;
}

.latestposts_avatar img {
	display: block;
	width: 36px;
	height: 36px;
	border-radius: 7px;
	object-fit: cover;
}

.latestposts_mark {
	display: inline-block;
	box-sizing: border-box;
	width: 9px;
	height: 9px;
	margin-inline-end: 5px;
	border-radius: 50%;
	background: currentColor;
}

.latestposts_mark svg {
	display: block;
	fill: #fff;
}

.latestposts_hot {
	width: 15px;
	height: 15px;
	padding: 2.5px;
	background: var(--latestposts-hot);
	vertical-align: -2px;
}

.latestposts_avatar + .latestposts_text .latestposts_mark {
	position: absolute;
	top: -4px;
	inset-inline-start: 27px;
	width: 13px;
	height: 13px;
	margin: 0;
	border: 2px solid var(--latestposts-ring);
}

.latestposts_avatar + .latestposts_text .latestposts_hot {
	top: -7px;
	inset-inline-start: 24px;
	width: 19px;
	height: 19px;
}

.latestposts_nothing {
	padding: 18px 9px;
	text-align: center;
}

.latestposts_footer td {
	padding: 6px 9px;
}

.latestposts_footer div {
	display: flex;
	justify-content: space-between;
	gap: 8px;
}

/* The preview card */
.latestposts_float {
	position: absolute;
	z-index: 10;
	box-sizing: border-box;
	width: 310px;
	border-radius: 8px;
	box-shadow: 0 10px 34px rgba(0, 0, 0, 0.22);
	text-align: start;
	visibility: hidden;
	opacity: 0;
	transition: opacity 0.15s, visibility 0.15s;
}

.latestposts_float.latestposts_open {
	visibility: visible;
	opacity: 1;
}

.latestposts_right .latestposts_float {
	right: calc(100% + 13px);
}

.latestposts_left .latestposts_float {
	left: calc(100% + 13px);
}

.latestposts_float::after {
	content: "";
	position: absolute;
	top: var(--latestposts-arrow, 24px);
	width: 11px;
	height: 11px;
	border: inherit;
	border-bottom: 0;
	border-left: 0;
	background: inherit;
	transform: rotate(45deg);
}

.latestposts_right .latestposts_float::after {
	right: -7px;
}

.latestposts_left .latestposts_float::after {
	left: -7px;
	transform: rotate(225deg);
}

.latestposts_card_head {
	display: flex;
	align-items: center;
	gap: 10px;
	padding: 12px 14px 0;
}

.latestposts_card_text {
	padding: 10px 14px 13px;
	line-height: 1.5;
	overflow-wrap: anywhere;
}

.latestposts_card_text:empty {
	padding-bottom: 0;
}

.latestposts_card_foot {
	display: flex;
	align-items: center;
	justify-content: space-between;
	gap: 10px;
	padding: 8px 14px;
	border-width: 1px 0 0;
	border-radius: 0 0 7px 7px;
}

.latestposts_people {
	display: flex;
	align-items: center;
}

.latestposts_people img {
	width: 22px;
	height: 22px;
	margin-inline-end: -7px;
	border: 2px solid var(--latestposts-ring);
	border-radius: 50%;
	object-fit: cover;
}

.latestposts_people img + span {
	margin-inline-start: 14px;
}

@media (max-width: 768px) {
	.latestposts_layout {
		display: block;
	}

	.latestposts_float {
		display: none;
	}
}

@media (prefers-reduced-motion: reduce) {
	.latestposts_float {
		transition: none;
	}
}
';
}

/* ---------- Forum index ---------- */

/**
 * Lets MyBB load the templates together with the rest, in one query.
 */
function latestposts_cache_templates()
{
	global $templatelist;

	if(defined('THIS_SCRIPT') && THIS_SCRIPT == 'index.php')
	{
		$templatelist .= ','.implode(',', array_keys(latestposts_templates()));
	}
}

function latestposts_index()
{
	global $mybb, $lang, $templates, $theme, $forums, $collapse;

	$where = latestposts_where();
	if($where === false)
	{
		return;
	}

	$limit = (int)$mybb->settings['latestposts_threadcount'];
	$limit = $limit > 0 ? min($limit, 100) : 8;

	$latest = latestposts_fetch($where, 't.lastpost DESC', $limit);
	if(!$latest)
	{
		return;
	}

	$lang->load('latestposts');

	$busy = latestposts_busy_threads();
	$lists = array('latest' => $latest);
	if($mybb->settings['latestposts_showtabs'])
	{
		// Recent ones only, so that this never has to go through years of threads
		$recent = TIME_NOW - 86400 * 90;
		$lists['unanswered'] = latestposts_fetch("{$where} AND t.replies='0' AND t.closed<>'1' AND t.lastpost>'{$recent}'", 't.lastpost DESC', $limit);
		if((int)$mybb->settings['latestposts_hotreplies'] > 0)
		{
			$lists['hot'] = latestposts_fetch_hot($where, $busy, $limit);
		}
	}

	$cards = $mybb->settings['latestposts_showpreview'] ? latestposts_fetch_cards($lists) : false;

	$rows = array('latest' => '', 'unanswered' => '', 'hot' => '');
	foreach($lists as $tab => $threads)
	{
		$rows[$tab] = latestposts_build_rows($tab, $threads, $busy, $cards);
	}
	$posts = $rows['latest'];
	$unanswered = $rows['unanswered'];
	$hot = $rows['hot'];

	$tabs = $hottab = '';
	if($mybb->settings['latestposts_showtabs'])
	{
		if(isset($lists['hot']))
		{
			eval('$hottab = "'.$templates->get('latestposts_tabs_hot').'";');
		}
		eval('$tabs = "'.$templates->get('latestposts_tabs').'";');
	}

	$newposts = '';
	$newtext = latestposts_new_text($where);
	if($newtext !== '')
	{
		eval('$newposts = "'.$templates->get('latestposts_new').'";');
	}

	$footer = '';
	$footerlinks = array();
	if($mybb->usergroup['cansearch'])
	{
		$footerlinks[] = $mybb->user['uid']
			? '<a href="search.php?action=getnew">'.$lang->latestposts_view_new.'</a>'
			: '<a href="search.php?action=getdaily">'.$lang->latestposts_view_today.'</a>';
	}
	if($mybb->user['uid'])
	{
		$footerlinks[] = '<a href="misc.php?action=markread&amp;my_post_key='.$mybb->post_code.'">'.$lang->latestposts_mark_all.'</a>';
	}
	if($footerlinks)
	{
		$footerlinks = implode('', $footerlinks);
		eval('$footer = "'.$templates->get('latestposts_footer').'";');
	}

	// MyBB's own script does the collapsing, and remembers it in a cookie
	$is_collapsed = in_array('latestposts', $collapse);
	$expaltext = $is_collapsed ? $lang->expcol_expand : $lang->expcol_collapse;
	$collapsed_img = $is_collapsed ? '_collapsed' : '';
	$collapsed_thead = $is_collapsed ? ' thead_collapsed' : '';
	$collapsed_style = $is_collapsed ? 'display: none;' : '';

	$side = $mybb->settings['latestposts_rightorleft'] == 'left' ? 'left' : 'right';

	eval('$sidebar = "'.$templates->get('latestposts_sidebar').'";');
	eval('$forums = "'.$templates->get('latestposts_layout').'";');
}

/**
 * Builds the rows of one tab.
 */
function latestposts_build_rows($tab, $threads, $busy, $cards)
{
	global $mybb, $lang, $templates, $parser, $forum_cache;

	$rows = '';
	$hidden = $tab == 'latest' ? '' : ' hidden="hidden"';

	if(!$threads)
	{
		eval('$rows = "'.$templates->get('latestposts_empty').'";');
		return $rows;
	}

	$showavatars = latestposts_show_avatars();
	$altbg = 'trow2';

	foreach($threads as $thread)
	{
		$altbg = $altbg == 'trow1' ? 'trow2' : 'trow1';
		$subject = htmlspecialchars_uni($parser->parse_badwords($thread['subject']));

		$status = $thread['unread'] ? 'latestposts_unread' : 'latestposts_read';
		$postlink = get_thread_link($thread['tid'], 0, $thread['unread'] ? 'newpost' : 'lastpost');

		// The browser's own tooltip would cover the card
		$linktitle = '';
		if($cards === false)
		{
			$linktitle = $thread['unread'] ? $lang->latestposts_goto_unread : $lang->latestposts_goto_last;
		}

		$mark = '';
		if(isset($busy[$thread['tid']]))
		{
			$title = $lang->sprintf($lang->latestposts_busy, my_number_format($busy[$thread['tid']]));
			$mark = '<span class="latestposts_mark latestposts_hot" role="img" aria-label="'.$title.'" title="'.$title.'"><svg viewBox="0 0 16 16" aria-hidden="true"><path d="M8.6.6c.3 2.500-1 3.600-2.200 5C5.200 7 4 8.300 4 10.400 4 13.500 6 15.400 8.200 15.400c2.500 0 4.300-1.800 4.300-4.400 0-2-.9-3.300-1.700-4.300-.1 1.100-.5 1.800-1.200 2.200C10 5.800 10.200 2.700 8.600.6z"/></svg></span>';
		}
		elseif($thread['unread'])
		{
			$mark = '<span class="latestposts_mark latestposts_dot" role="img" aria-label="'.$lang->latestposts_unread.'"></span>';
		}

		$prefix = '';
		if($thread['prefix'] && $mybb->settings['latestposts_showprefix'])
		{
			$threadprefix = build_prefixes($thread['prefix']);
			if(!empty($threadprefix['displaystyle'])) // Not set when the prefix was deleted
			{
				$prefix = '<span class="latestposts_prefix">'.$threadprefix['displaystyle'].'</span>';
			}
		}

		$lastposterlink = htmlspecialchars_uni($thread['lastposter'] !== '' ? $thread['lastposter'] : $lang->guest);
		if($thread['lastposteruid'])
		{
			$lastposterlink = build_profile_link(
				format_name($lastposterlink, (int)$thread['usergroup'], (int)$thread['displaygroup']),
				$thread['lastposteruid']
			);
		}

		$forumlink = '';
		if($mybb->settings['latestposts_showforum'])
		{
			$forumname = htmlspecialchars_uni(strip_tags($forum_cache[$thread['fid']]['name']));
			$forumlink = '<a href="'.get_forum_link($thread['fid']).'">'.$forumname.'</a>';
		}

		// Isolated, so that mixing Hebrew and English does not change their order
		$details = '<bdi>'.$lastposterlink.'</bdi>';
		if($forumlink && $cards === false)
		{
			$details .= ' &middot; <bdi>'.$forumlink.'</bdi>';
		}

		$posttime = '';
		if($mybb->settings['latestposts_showtime'])
		{
			$posttime = '<span class="latestposts_time" title="'.strip_tags(my_date('normal', $thread['lastpost'])).'">'.latestposts_short_time($thread['lastpost']).'</span>';
		}

		$avatar = '';
		if($showavatars)
		{
			$useravatar = format_avatar($thread['avatar']);
			eval('$avatar = "'.$templates->get('latestposts_post_avatar').'";');
		}

		$card = '';
		if($cards !== false)
		{
			$preview = isset($cards[$thread['tid']]['preview']) ? $cards[$thread['tid']]['preview'] : '';

			$cardinfo = array();
			if($forumlink)
			{
				$cardinfo[] = '<bdi>'.$lang->sprintf($lang->latestposts_in, $forumlink).'</bdi>';
			}
			if($mybb->settings['latestposts_showtime'])
			{
				$cardinfo[] = '<bdi>'.my_date('relative', $thread['lastpost']).'</bdi>';
			}
			$cardinfo = implode(' &middot; ', $cardinfo);

			$people = '';
			if($showavatars && !empty($cards[$thread['tid']]['people']))
			{
				foreach($cards[$thread['tid']]['people'] as $person)
				{
					$personavatar = format_avatar($person['avatar']);
					$people .= '<img src="'.$personavatar['image'].'" alt="" title="'.htmlspecialchars_uni($person['username']).'" loading="lazy" />';
				}
			}

			$replies = $lang->latestposts_no_replies;
			if($thread['replies'])
			{
				$replies = $thread['replies'] == 1 ? $lang->latestposts_one_reply : $lang->sprintf($lang->latestposts_replies, my_number_format($thread['replies']));
			}

			$markread = '';
			if($thread['unread'])
			{
				$markread = '<a href="#" role="button" class="latestposts_markread">'.$lang->latestposts_mark_read.'</a>';
			}

			eval('$card = "'.$templates->get('latestposts_card').'";');
		}

		eval('$rows .= "'.$templates->get('latestposts_post').'";');
	}

	return $rows;
}

function latestposts_show_avatars()
{
	global $mybb;

	// Members can turn avatars off in their own options
	return $mybb->settings['latestposts_showavatar'] && (!$mybb->user['uid'] || $mybb->user['showavatars']);
}

/**
 * "5m", "3h" or "2d", and the date for anything older than a month.
 */
function latestposts_short_time($time)
{
	global $mybb, $lang;

	$age = TIME_NOW - $time;
	if($age < 60)
	{
		return $lang->latestposts_now;
	}
	if($age < 3600)
	{
		return $lang->sprintf($lang->latestposts_minutes, floor($age / 60));
	}
	if($age < 86400)
	{
		return $lang->sprintf($lang->latestposts_hours, floor($age / 3600));
	}
	if($age < 86400 * 30)
	{
		return $lang->sprintf($lang->latestposts_days, floor($age / 86400));
	}

	return my_date($mybb->settings['dateformat'], $time, '', 0);
}

/* ---------- Finding threads ---------- */

/**
 * Returns the condition for threads that the current user may read, or false if
 * nothing should be shown. Every query about threads or posts has to use it.
 */
function latestposts_where()
{
	global $mybb, $db;

	$skip = trim($mybb->settings['latestposts_forumskip']);
	if($skip == '-1') // "All forums" was selected
	{
		return false;
	}

	// Covers view permissions, forum passwords and inactive forums
	$hidden = latestposts_ids($skip.','.get_unviewable_forums(true).','.get_inactive_forums());

	// Forums where users may only see the threads that they started
	$own_only = array();
	foreach((array)forum_permissions() as $fid => $permissions)
	{
		if(!empty($permissions['canonlyviewownthreads']))
		{
			$own_only[] = (int)$fid;
		}
	}

	$uid = (int)$mybb->user['uid'];
	if(!$uid) // Guests share uid 0, so no thread is provably their own
	{
		$hidden = array_merge($hidden, $own_only);
		$own_only = array();
	}

	// Only approved threads: not drafts, unapproved, deleted, or "moved" redirects
	$where = "t.visible='1' AND t.closed NOT LIKE 'moved|%'";
	if($hidden)
	{
		$where .= ' AND t.fid NOT IN ('.implode(',', $hidden).')';
	}
	if($own_only)
	{
		$where .= " AND (t.uid='{$uid}' OR t.fid NOT IN (".implode(',', $own_only).'))';
	}

	// Threads by hidden posters stay out until somebody else replies
	$posters = array();
	$names = array_filter(array_map('trim', explode(',', $mybb->settings['latestposts_hideusers'])), 'strlen');
	if($names)
	{
		$names = array_map(array($db, 'escape_string'), array_map('my_strtolower', $names));
		// MySQL ignores case by itself, and can use the index without LOWER()
		$field = in_array($db->type, array('mysql', 'mysqli')) ? 'username' : 'LOWER(username)';
		$posters[] = "{$field} IN ('".implode("','", $names)."')";
	}
	$groups = trim($mybb->settings['latestposts_hidegroups']);
	if($groups == '-1')
	{
		$posters[] = 'uid>0';
	}
	elseif($groups = latestposts_ids($groups))
	{
		$posters[] = 'usergroup IN ('.implode(',', $groups).')';
	}
	if($posters)
	{
		$where .= " AND (t.lastposteruid<>t.uid OR t.uid NOT IN (SELECT uid FROM ".TABLE_PREFIX."users WHERE ".implode(' OR ', $posters)."))";
	}

	return $where;
}

/**
 * Whether MyBB remembers what the current user has read.
 */
function latestposts_tracks_read()
{
	global $mybb;

	return $mybb->user['uid'] && $mybb->settings['threadreadcut'] > 0;
}

function latestposts_read_joins()
{
	global $mybb;

	$uid = (int)$mybb->user['uid'];

	return "
		LEFT JOIN ".TABLE_PREFIX."threadsread tr ON (tr.tid=t.tid AND tr.uid='{$uid}')
		LEFT JOIN ".TABLE_PREFIX."forumsread fr ON (fr.fid=t.fid AND fr.uid='{$uid}')";
}

/**
 * Returns threads by thread id, in the requested order. Sort by lastpost alone:
 * with a second column the database cannot use its index, and sorts every thread.
 */
function latestposts_fetch($where, $order, $limit)
{
	global $mybb, $db;

	// MyBB remembers what members have read for "threadreadcut" days. Anything
	// older counts as read, as it does in the rest of the forum.
	$track_read = latestposts_tracks_read();
	$read_cutoff = TIME_NOW - (int)$mybb->settings['threadreadcut'] * 86400;
	$read_fields = $read_joins = '';
	if($track_read)
	{
		$read_fields = ', tr.dateline AS threadread, fr.dateline AS forumread';
		$read_joins = latestposts_read_joins();
	}

	$query = $db->query("
		SELECT t.tid, t.fid, t.subject, t.prefix, t.replies, t.lastpost, t.lastposter, t.lastposteruid, u.usergroup, u.displaygroup, u.avatar{$read_fields}
		FROM ".TABLE_PREFIX."threads t
		LEFT JOIN ".TABLE_PREFIX."users u ON (u.uid=t.lastposteruid){$read_joins}
		WHERE {$where}
		ORDER BY {$order}
		LIMIT {$limit}
	");

	$threads = array();
	while($thread = $db->fetch_array($query))
	{
		$thread['unread'] = $track_read && $thread['lastpost'] > max($read_cutoff, (int)$thread['threadread'], (int)$thread['forumread']);
		$threads[$thread['tid']] = $thread;
	}

	return $threads;
}

/**
 * Returns the number of replies in the past day, by thread id, for threads that
 * have enough of them. The numbers are the same for everyone, so they are kept
 * for five minutes. They say nothing about who may see the threads.
 */
function latestposts_busy_threads()
{
	global $mybb, $db, $cache;

	$minimum = (int)$mybb->settings['latestposts_hotreplies'];
	if($minimum < 1)
	{
		return array();
	}

	$busy = $cache->read('latestposts');
	if(is_array($busy) && $busy['minimum'] == $minimum && $busy['time'] > TIME_NOW - 300)
	{
		return $busy['threads'];
	}

	$threads = array();
	$query = $db->query("
		SELECT p.tid, COUNT(p.pid) AS replies
		FROM ".TABLE_PREFIX."posts p
		INNER JOIN ".TABLE_PREFIX."threads t ON (t.tid=p.tid)
		WHERE p.dateline>'".(TIME_NOW - 86400)."' AND p.visible='1' AND p.pid<>t.firstpost AND t.visible='1'
		GROUP BY p.tid
		HAVING COUNT(p.pid)>={$minimum}
		ORDER BY replies DESC
		LIMIT 200
	");
	while($thread = $db->fetch_array($query))
	{
		$threads[(int)$thread['tid']] = (int)$thread['replies'];
	}

	$cache->update('latestposts', array('time' => TIME_NOW, 'minimum' => $minimum, 'threads' => $threads));

	return $threads;
}

function latestposts_fetch_hot($where, $busy, $limit)
{
	if(!$busy)
	{
		return array();
	}

	$found = latestposts_fetch($where.' AND t.tid IN ('.implode(',', array_keys($busy)).')', 't.lastpost DESC', count($busy));

	$threads = array();
	foreach(array_keys($busy) as $tid) // Busiest first
	{
		if(isset($found[$tid]) && count($threads) < $limit)
		{
			$threads[$tid] = $found[$tid];
		}
	}

	return $threads;
}

/**
 * Returns the text about threads with new posts since the last visit, or ''.
 */
function latestposts_new_text($where)
{
	global $mybb, $db, $lang;

	if(!$mybb->settings['latestposts_shownew'] || !latestposts_tracks_read() || !$mybb->user['lastvisit'] || !$mybb->usergroup['cansearch'])
	{
		return '';
	}

	$uid = (int)$mybb->user['uid'];
	$lastvisit = (int)$mybb->user['lastvisit'];
	$query = $db->query("
		SELECT COUNT(t.tid) AS threads
		FROM ".TABLE_PREFIX."threads t".latestposts_read_joins()."
		WHERE {$where} AND t.lastpost>'{$lastvisit}' AND t.lastposteruid<>'{$uid}'
			AND (tr.dateline IS NULL OR t.lastpost>tr.dateline) AND (fr.dateline IS NULL OR t.lastpost>fr.dateline)
	");
	$threads = (int)$db->fetch_field($query, 'threads');
	if(!$threads)
	{
		return '';
	}

	return $threads == 1 ? $lang->latestposts_new_one : $lang->sprintf($lang->latestposts_new_many, my_number_format($threads));
}

/* ---------- Preview cards ---------- */

/**
 * Returns the last post and the recent posters of threads, by thread id. Only
 * for threads from latestposts_fetch(), which the user may read.
 */
function latestposts_fetch_cards($lists)
{
	global $mybb, $db;

	$cards = $lastposts = array();
	foreach($lists as $threads)
	{
		foreach($threads as $tid => $thread)
		{
			$cards[(int)$tid] = array('preview' => '', 'people' => array());
		}
	}
	if(!$cards)
	{
		return $cards;
	}
	$tids = implode(',', array_keys($cards));

	$ignored = !empty($mybb->user['ignorelist']) ? latestposts_ids($mybb->user['ignorelist']) : array();

	$query = $db->query("
		SELECT p.pid, p.tid, p.uid, p.message
		FROM ".TABLE_PREFIX."posts p
		INNER JOIN ".TABLE_PREFIX."threads t ON (t.tid=p.tid AND t.lastpost=p.dateline)
		WHERE p.tid IN ({$tids}) AND p.visible='1'
		ORDER BY p.pid
	");
	while($post = $db->fetch_array($query))
	{
		$lastposts[$post['tid']] = $post;
	}
	foreach($lastposts as $tid => $post)
	{
		if(!in_array($post['uid'], $ignored))
		{
			$cards[$tid]['preview'] = latestposts_excerpt($post['message']);
		}
	}

	if(latestposts_show_avatars())
	{
		// Within a week of the last post, so that long threads stay cheap
		$query = $db->query("
			SELECT p.tid, u.uid, u.username, u.avatar, MAX(p.dateline) AS latest
			FROM ".TABLE_PREFIX."posts p
			INNER JOIN ".TABLE_PREFIX."threads t ON (t.tid=p.tid)
			INNER JOIN ".TABLE_PREFIX."users u ON (u.uid=p.uid)
			WHERE p.tid IN ({$tids}) AND p.visible='1' AND p.dateline>=t.lastpost-604800
			GROUP BY p.tid, u.uid, u.username, u.avatar
			ORDER BY latest DESC
		");
		while($person = $db->fetch_array($query))
		{
			if(count($cards[$person['tid']]['people']) < 4 && !in_array($person['uid'], $ignored))
			{
				$cards[$person['tid']]['people'][] = $person;
			}
		}
	}

	return $cards;
}

/**
 * Turns a post into a short plain text. Quotes and code say little in a preview,
 * and the content of spoiler and "hide" tags must not show up in one.
 */
function latestposts_excerpt($message)
{
	global $parser;

	$removed = 'quote|code|php|img|video|attachment|spoiler\w*|hid\w*';
	do // Innermost first, so that nested tags are removed as a whole
	{
		$before = $message;
		$message = preg_replace('#\[('.$removed.')(?:[=\s][^\]]*)?\](?:(?!\[(?:'.$removed.')(?:[=\s][^\]]*)?\]).)*?\[/\1\]#is', ' ', $message);
		if($message === null)
		{
			return '';
		}
	}
	while($message !== $before);

	// A tag that was never closed: what follows it could be hidden as well
	$message = preg_replace('#\[(?:spoiler\w*|hid\w*)(?:[=\s][^\]]*)?\].*#is', ' ', $message);

	$message = preg_replace('#\[/?[a-z*][^\[\]]*\]#i', '', $message);
	$message = trim(preg_replace('#\s+#u', ' ', $parser->parse_badwords($message)));

	if(my_strlen($message) > 180)
	{
		$message = rtrim(my_substr($message, 0, 180)).'...';
	}

	return htmlspecialchars_uni($message);
}

/**
 * Marks one thread as read, for the button in the preview card.
 */
function latestposts_mark_read()
{
	global $mybb, $lang;

	if($mybb->get_input('action') != 'latestposts_markread')
	{
		return;
	}

	$threads = array();
	$where = latestposts_where();
	if($mybb->request_method == 'post' && $mybb->user['uid'] && $where !== false && verify_post_check($mybb->get_input('my_post_key'), true))
	{
		$tid = $mybb->get_input('tid', MyBB::INPUT_INT);
		$threads = latestposts_fetch("{$where} AND t.tid='{$tid}'", 't.tid', 1);
	}

	header('Content-type: application/json; charset=UTF-8');
	if(!$threads)
	{
		echo json_encode(array('success' => false));
		exit;
	}

	require_once MYBB_ROOT.'inc/functions_indicators.php';
	$thread = reset($threads);
	mark_thread_read($thread['tid'], $thread['fid']);

	$lang->load('latestposts');
	echo json_encode(array('success' => true, 'newposts' => latestposts_new_text($where)));
	exit;
}

/**
 * Turns a comma separated list into unique, positive integers.
 */
function latestposts_ids($list)
{
	return array_values(array_unique(array_filter(array_map('intval', explode(',', $list)), 'latestposts_is_id')));
}

function latestposts_is_id($id)
{
	return $id > 0;
}
