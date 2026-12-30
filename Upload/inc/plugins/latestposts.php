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
		'version'       => '6.0.1',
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
	global $db;

	latestposts_remove_legacy_templates();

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
			'value'       => '15'
		),
		'latestposts_forumskip' => array(
			'title'       => $lang->forums_to_skip,
			'description' => $lang->forums_to_skip_desc,
			'optionscode' => 'forumselect',
			'value'       => ''
		),
		'latestposts_showtime' => array(
			'title'       => $lang->latestposts_showtime,
			'description' => '',
			'optionscode' => 'yesno',
			'value'       => '1'
		),
		'latestposts_showforum' => array(
			'title'       => $lang->latestposts_showforum,
			'description' => '',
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

		'latestposts_sidebar' => '<table border="0" cellspacing="{$theme[\'borderwidth\']}" cellpadding="{$theme[\'tablespace\']}" class="tborder">
	<thead>
		<tr>
			<td class="thead{$collapsed_thead}">
				<div class="expcolimage"><img src="{$theme[\'imgdir\']}/collapse{$collapsed_img}.png" id="latestposts_img" class="expander" alt="{$expaltext}" title="{$expaltext}" /></div>
				<div><strong>{$lang->latest_posts_title}</strong></div>
			</td>
		</tr>
	</thead>
	<tbody style="{$collapsed_style}" id="latestposts_e">
		{$posts}
	</tbody>
</table>',

		'latestposts_post' => '<tr>
	<td class="{$altbg} latestposts_post">
		{$avatar}
		<div class="latestposts_text">
			<a href="{$postlink}" class="{$status}" title="{$linktitle}" dir="auto">{$subject}</a><br />
			<span class="smalltext">{$details}</span>
		</div>
	</td>
</tr>',

		'latestposts_post_avatar' => '<img src="{$useravatar[\'image\']}" class="latestposts_avatar" alt="" width="32" height="32" loading="lazy" />'
	);
}

function latestposts_css()
{
	return '.latestposts_layout {
	display: flex;
	align-items: flex-start;
	gap: 1%;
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
	flex: 0 0 25%;
	min-width: 0;
	margin-bottom: 1em;
}

.latestposts_post {
	overflow-wrap: anywhere;
}

.latestposts_avatar {
	float: left;
	object-fit: cover;
}

.latestposts_avatar + .latestposts_text {
	margin-left: 40px;
}

[dir="rtl"] .latestposts_avatar {
	float: right;
}

[dir="rtl"] .latestposts_avatar + .latestposts_text {
	margin-left: 0;
	margin-right: 40px;
}

.latestposts_unread {
	font-weight: bold;
}

.latestposts_unread::before {
	content: "\\25CF\\00A0";
}

@media (max-width: 768px) {
	.latestposts_layout {
		display: block;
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
	global $mybb, $lang, $templates, $theme, $parser, $forums, $forum_cache, $collapse;

	$threads = latestposts_fetch_threads();
	if(!$threads)
	{
		return;
	}

	$lang->load('latestposts');

	// Members can turn avatars off in their own options
	$showavatars = $mybb->settings['latestposts_showavatar'] && (!$mybb->user['uid'] || $mybb->user['showavatars']);

	$posts = '';
	foreach($threads as $thread)
	{
		$altbg = alt_trow();
		$subject = htmlspecialchars_uni($parser->parse_badwords($thread['subject']));

		if($thread['unread'])
		{
			$status = 'latestposts_unread';
			$linktitle = $lang->latestposts_goto_unread;
			$postlink = get_thread_link($thread['tid'], 0, 'newpost');
		}
		else
		{
			$status = 'latestposts_read';
			$linktitle = $lang->latestposts_goto_last;
			$postlink = get_thread_link($thread['tid'], 0, 'lastpost');
		}

		$lastposterlink = htmlspecialchars_uni($thread['lastposter'] !== '' ? $thread['lastposter'] : $lang->guest);
		if($thread['lastposteruid'])
		{
			$lastposterlink = build_profile_link(
				format_name($lastposterlink, (int)$thread['usergroup'], (int)$thread['displaygroup']),
				$thread['lastposteruid']
			);
		}

		$details = array($lastposterlink);
		if($mybb->settings['latestposts_showforum'])
		{
			$forumname = htmlspecialchars_uni(strip_tags($forum_cache[$thread['fid']]['name']));
			$details[] = '<a href="'.get_forum_link($thread['fid']).'">'.$forumname.'</a>';
		}
		if($mybb->settings['latestposts_showtime'])
		{
			$details[] = my_date('relative', $thread['lastpost']);
		}
		// Isolated, so that mixing Hebrew and English does not change their order
		$details = '<bdi>'.implode('</bdi> &middot; <bdi>', $details).'</bdi>';

		$avatar = '';
		if($showavatars)
		{
			$useravatar = format_avatar($thread['avatar']);
			eval('$avatar = "'.$templates->get('latestposts_post_avatar').'";');
		}

		eval('$posts .= "'.$templates->get('latestposts_post').'";');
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
 * Returns the most recently active threads that the current user may read.
 */
function latestposts_fetch_threads()
{
	global $mybb, $db;

	$skip = trim($mybb->settings['latestposts_forumskip']);
	if($skip == '-1') // "All forums" was selected
	{
		return array();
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

	$limit = (int)$mybb->settings['latestposts_threadcount'];
	$limit = $limit > 0 ? min($limit, 100) : 15;

	// MyBB remembers what members have read for "threadreadcut" days. Anything
	// older counts as read, as it does in the rest of the forum.
	$track_read = $uid && $mybb->settings['threadreadcut'] > 0;
	$read_cutoff = TIME_NOW - (int)$mybb->settings['threadreadcut'] * 86400;
	$read_fields = $read_joins = '';
	if($track_read)
	{
		$read_fields = ', tr.dateline AS threadread, fr.dateline AS forumread';
		$read_joins = "
			LEFT JOIN ".TABLE_PREFIX."threadsread tr ON (tr.tid=t.tid AND tr.uid='{$uid}')
			LEFT JOIN ".TABLE_PREFIX."forumsread fr ON (fr.fid=t.fid AND fr.uid='{$uid}')";
	}

	$query = $db->query("
		SELECT t.tid, t.fid, t.subject, t.lastpost, t.lastposter, t.lastposteruid, u.usergroup, u.displaygroup, u.avatar{$read_fields}
		FROM ".TABLE_PREFIX."threads t
		LEFT JOIN ".TABLE_PREFIX."users u ON (u.uid=t.lastposteruid){$read_joins}
		WHERE {$where}
		ORDER BY t.lastpost DESC, t.tid DESC
		LIMIT {$limit}
	");

	$threads = array();
	while($thread = $db->fetch_array($query))
	{
		$thread['unread'] = $track_read && $thread['lastpost'] > max($read_cutoff, (int)$thread['threadread'], (int)$thread['forumread']);
		$threads[] = $thread;
	}

	return $threads;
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
