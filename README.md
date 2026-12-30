![Latest Posts sidebar for MyBB 1.8](docs/banner.png)

# Latest Posts sidebar

A MyBB 1.8 plugin that puts your forum's freshest conversations right next to the forum list.

**[Download the latest version](https://github.com/danielmitrov/mybb-latest-posts/releases/latest)** · [MyBB Extend page](https://community.mybb.com/mods.php?action=view&pid=291) · [Support thread](https://community.mybb.com/thread-162649.html)

![The sidebar on a forum index](docs/index.png)

## Features

- **Peek inside.** Point at a thread to see its last post, its forum and who's talking, without leaving the page.
- **Three tabs.** Latest, Unanswered for the threads that still need a reply, and Hot for the ones everybody is in.
- **Unread posts pop.** A dot and a bold title mark what's new, one click opens the first unread post, and a line at the top tells members what they missed.
- **Private stays private.** People only see threads they're allowed to read, and previews follow the same rules. Drafts and unapproved threads are never listed.
- **Part of your theme.** It uses MyBB's own styles, so it takes on your colors, with thread prefixes and group colors included.
- **Quiet bots.** Keep the threads of chosen members or groups out until somebody else replies.
- **Your layout.** Left or right, up to 100 posts, any forum skipped, and every part can be turned off.
- **Fast.** It adds about 5 to 7 ms to the index page of a test forum with a million posts.
- **No template edits.** It's added by a hook, so turning the plugin off leaves nothing behind on the index page.
- **English and Hebrew**, with right-to-left support.

On narrow screens the sidebar moves below the forum list. On touch screens a tap simply opens the thread.

## Install

1. Download the zip from the [latest release](https://github.com/danielmitrov/mybb-latest-posts/releases/latest).
2. Upload the contents of its `Upload` folder to your forum's root folder.
3. In the Admin CP, go to **Configuration → Plugins** and choose **Install & Activate**.

Tested on MyBB 1.8.41 with PHP 7.4 and 8.3, on MariaDB 11.4.

## Upgrade

1. **Deactivate** the plugin. Don't uninstall it, or you'll lose your settings.
2. Upload the new files.
3. Activate it again.

Coming from 5.1.1 or older? Changes you made to the old sidebar templates will be lost, so back them up first. If you used a modified version or edited the index template yourself, uninstall it and revert the index template before installing this one.

Coming from 6.0? If you customized the plugin's templates, revert them after upgrading and make your changes again. The design is new, and old copies don't fit it.

## Settings

You'll find them in the Admin CP under **Configuration → Settings → Latest Posts settings**.

![The plugin's settings](docs/settings.png)

## Customize

- **Templates:** they all start with `latestposts_`, in the *Latest Posts* group.
- **Styles:** the plugin adds `latestposts.css` to the index page. Override its `.latestposts_*` classes in your own theme's stylesheet, since the plugin replaces its own copy when it's activated. Dark themes can set `--latestposts-hover` and `--latestposts-ring` on `.latestposts_layout`.
- **Translations:** copy the two `latestposts.lang.php` files from `inc/languages/english` to your language's folder and translate them.

## Credits

Made by [Daniel Mitrov](https://danielmitrov.com/). Thanks to [dragonexpert](https://community.mybb.com/user-24419.html) for part of the original code, and to everyone who posted fixes in the support thread over the years.

Published under the [GPL, version 3](LICENSE).
