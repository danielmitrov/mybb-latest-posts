![Latest Posts sidebar for MyBB 1.8](docs/banner.png)

# Latest Posts sidebar

A MyBB 1.8 plugin that puts your forum's freshest conversations right next to the forum list.

**[Download the latest version](https://github.com/danielmitrov/mybb-latest-posts/releases/latest)** · [MyBB Extend page](https://community.mybb.com/mods.php?action=view&pid=291) · [Support thread](https://community.mybb.com/thread-162649.html)

![The sidebar on a forum index](docs/index.png)

## Features

- **Unread posts pop.** A dot and a bold title mark everything new, and one click opens the first post a member hasn't read.
- **Faces, not just titles.** Every row shows who posted, where and when, with their avatar.
- **Private stays private.** People only see threads they're allowed to read. Drafts and unapproved threads are never listed.
- **Your layout.** Left or right, up to 100 posts, any forum skipped. Members can collapse it with a click.
- **Small screens.** The sidebar moves below the forum list when space is tight.
- **No template edits.** It's added by a hook, so turning the plugin off leaves nothing behind on the index page.
- **English and Hebrew**, with right-to-left support.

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

## Settings

You'll find them in the Admin CP under **Configuration → Settings → Latest Posts settings**.

![The plugin's settings](docs/settings.png)

## Customize

- **Templates:** `latestposts_layout`, `latestposts_sidebar`, `latestposts_post` and `latestposts_post_avatar`, in the *Latest Posts* group. Your customized copies are kept when you upgrade from 6.0 on.
- **Styles:** the plugin adds `latestposts.css` to the index page. Override its `.latestposts_*` classes in your own theme's stylesheet, since the plugin replaces its own copy when it's activated.
- **Translations:** copy the two `latestposts.lang.php` files from `inc/languages/english` to your language's folder and translate them.

## Credits

Made by [Daniel Mitrov](https://danielmitrov.com/). Thanks to [dragonexpert](https://community.mybb.com/user-24419.html) for part of the original code, and to everyone who posted fixes in the support thread over the years.

Published under the [GPL, version 3](LICENSE).
