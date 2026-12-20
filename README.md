# Pacer

![License](https://img.shields.io/badge/license-MIT-blue.svg) [![Latest Stable Version](https://img.shields.io/packagist/v/ernestdefoe/pacer.svg)](https://packagist.org/packages/ernestdefoe/pacer)

A [Flarum 2](https://flarum.org) extension that limits how many new discussions each member can start in a tag, so nobody floods a busy section (a buy/sell/trade board, say) to keep their threads on the first page.

![The composer tells a member at the limit when they can post again, and offers a listing credit](screenshots/composer-credit.png)

## What it does

- **A limit per tag.** For example: 1 new discussion every 3 days in Buy/Sell/Trade. The window rolls: each discussion counts until that time has passed since it was started. A limit can cover the tag's child tags too.
- **Nothing resets it.** Hidden and deleted discussions still count, so deleting a thread and posting it again doesn't help. Moving your own discussion into a limited tag counts as starting one there.
- **More generous limits for groups.** Give a group its own limit (or no limit) on any tag. A member in several groups gets the most generous one. Administrators, and groups with the "Start discussions without posting limits" permission (Moderators by default), are never limited.
- **Told before they write.** The composer says how many discussions are left, or when the next one can start ("in 2 days", with the exact time). The server refuses an over-the-limit post with a clear message.
- **Fair from day one.** A new limit counts what members already posted in its window.
- **Kiosk.** With [Kiosk](https://github.com/ernestdefoe/kiosk) 1.7 or later, sell "Posting in a tag" credits for a limited tag. A member over the limit can choose to spend one; it is spent only once the discussion is posted. A posting pass lifts the limit while it lasts.

![A member with room left, in dark mode](screenshots/composer-left-dark.png)

<img src="screenshots/phone.png" width="300" alt="The notice on a phone">

## Install

```sh
composer require ernestdefoe/pacer
```

Then enable it in your admin panel under Extensions. It needs Flarum Tags.

## Update

```sh
composer update ernestdefoe/pacer
php flarum migrate
php flarum cache:clear
```

## Settings

- **Posting limits** (the extension's page): one card per limited tag: the tag, how many discussions, every how many hours or days, whether its child tags are included, and limits for groups.
- **Permissions**: "Start discussions without posting limits" (Moderators by default).

![The settings](screenshots/admin.png)

## Links

- [Support](https://ernestdefoe.online)
- [Packagist](https://packagist.org/packages/ernestdefoe/pacer)
- [Buy me a coffee](https://buymeacoffee.com/ernestdefoe)
