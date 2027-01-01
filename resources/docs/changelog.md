---
title: Changelog
last_updated: "2027-01-01"
---

Notable changes to the Bloom application, newest first. Any versions not listed here are automated deployment or dependency version updates with no user-facing changes.

## 2026-12-29 — Milestone 1.21 - Sequential mode

- **Sequential mode** — a new item in the left bar plays your timeline in order. It starts with the latest posts from each account, oldest first, then stays live and adds new posts to the end as they arrive. When you've caught up, the last post stays up until there's a new one.
- **Jump ahead in the queue** — clicking a post in the queue now carries on from there. Before, the feed went back to the posts you'd jumped over. They're now behind you, so Previous can still reach them.

### 2026-12-31 — Milestone 1.21.2

- **Fixed** — when your feed opened on an image, a video or a thread, the loading spinner stayed on top of it and hid the controls.

### 2026-12-31 — Milestone 1.21.3

- **Fixed** — when a post quoted a Bluesky post that was only a picture, video or link, Bloom didn't show the quoted post at all. A quoted picture with no text is now shown large, above the comment.
- **Fixed** — pictures in quoted posts that also had text were left out, on both Mastodon and Bluesky. They now appear as a small thumbnail beside the text, unless they're marked sensitive.

### 2027-01-01 — Milestone 1.21.4

- **Clearer names for the feed modes** — "Feed" is now **Loop recent**, and "Sequential" is now **Keep up**. When you switch, a message at the top says what the mode does.
- **Bloom remembers your mode** — it opens in the mode you last used, on any device. Each mode also has its own address, so you can bookmark either one.
- **Fixed** — when Loop recent ran out of posts, it stopped and told you to connect an account, even if you had one. It now goes back to the newest posts and plays them again, along with anything new, as it used to before 1.13. Keep up still waits on the last post.

### 2027-01-01 — Milestone 1.21.5

- **Tidier menu** — the Feed section is now called **Bloom**, and Settings is now **Configuration**. Accounts has moved into Configuration, and "Feed Settings" is now **Bloom Settings**. The pages themselves work as before.
- **Privacy and cookies in the menu** — the bottom of the menu now says who makes Bloom and links to both the Privacy Policy and the Cookie Policy. The single "Terms and Conditions" link, which opened the Privacy Policy, is gone.
- **Motion setting** — the Reduce motion tick box is now a choice of **Low**, **High** or **System**, like the theme. System follows your device, and you can now go back to it after choosing one of the others. Your existing choice carries over: on is now Low, and off is now High.

### 2027-01-01 — Milestone 1.21.6

- **@ for accounts that aren't on Bluesky** — the butterfly is now only for accounts on Bluesky's own servers. Accounts on other atproto servers, such as Blacksky's, have an @ instead, and Connected accounts shows which server they're on. Accounts on Bluesky's servers that use their own domain keep the butterfly.
- **Fixed** — pressing Save on Bloom Settings, or on one account's feed settings in Accounts, saved your changes without saying so. Both pages now tell you.

## 2026-12-28 — Milestone 1.20 - Reduced Motion support

- **Fixed** — hashtags used as part of a sentence were removed from the post's text, leaving a gap where the word should be. They now stay in the sentence. Hashtags listed at the end of a post are still left out of the text.
- **Hashtags on image posts** — posts with images or video now show their hashtags under the caption. Before, you could only see them in the queue.
- **Fixed** — hashtags listed at the end of a Mastodon post disappeared when it was shown as a replied-to or quoted post.
- **Fixed** — on Bluesky posts, things that aren't hashtags, such as "#1" or part of a web address, were shown as if they were.
- **Reduce Motion stills backgrounds and avatars** — with Reduce Motion on (or your device asking for it), animated banner backgrounds and avatars stay still, and the background no longer crossfades between posts.

### 2026-12-29 — Milestone 1.20.1

- **Clearer author credit** — under each post, the author of the main text now always comes first and is highlighted when other people are credited too. Whoever they're replying to or quoting comes next, then whoever reposted it. Replies didn't name the other person here before, and quotes had the two the wrong way round. Hover over an icon to see what it means.
- **Fixed** — when someone reposted a post that quotes another, Bloom didn't say who reposted it.

## 2026-12-24 — Milestone 1.19

- **Connect Bluesky without an app password** — enter your handle, approve Bloom on your own Bluesky server, and you're connected. It works with accounts on other servers as well as bsky.social. You can still use an app password if you prefer.
- **Convert to OAuth** — Bluesky accounts already connected with an app password have a new button in Connected accounts that moves them over. Your feeds and settings stay as they are, and you can delete the app password in Bluesky afterwards.
- **Clearer about what we store** — the form for adding a Bluesky account now says what Bloom keeps, and the Privacy Policy covers the new way of connecting. See Legal Changes for the details.
- **Fixed** — Bluesky accounts on servers other than bsky.social didn't load, because Bloom always asked bsky.social for their posts.

### 2026-12-26 — Milestone 1.19.1

- **Feed links from any atproto site** — when you add an algorithmic feed, you can now paste a link to it from Blacksky or any other atproto site, as well as from Bluesky. If you've connected more than one Bluesky account, Bloom tries each of them until one finds the feed.
- **Fixed** — pasting a link to a Bluesky feed often failed with "That feed couldn't be found", because Bloom couldn't look up links that had the author's handle in them.
- **Fixed** — when your Bluesky server was down or your sign-in had ended, searching for feeds said "No feeds found". Bloom now says what went wrong.

### 2026-12-26 — Milestone 1.19.2

- **Sign-up mentions passkeys sooner** — the sign-up form now says that you'll set up a passkey next, and warns you if your browser doesn't support them.
- **Less motion on the front page** — if your device is set to reduce motion, posts on the front page now fade in and out instead of zooming, blurring and flying in. Your own feed does the same, unless you've already saved your Feed settings or you change Reduce motion there.

### 2026-12-26 — Milestone 1.19.3

- **Who makes Bloom, and what it costs** — the front page now says who Bloom is a product of, and that basic access will remain free.

## 2026-12-23 — Milestone 1.18

- **New front page feed** — the front page now plays public posts written on kind.social, a moderated Mastodon server, instead of posts from anywhere on the fediverse. It only features people who have turned on discovery in their Mastodon settings, leaves out bots, and says which server the posts come from.
- **Link previews for Bloom** — sharing a link to Bloom on social media or in a chat now shows a title, description and image instead of a bare URL.
- **Clearer privacy policy** — the Privacy Policy now explains what happens to inactive accounts, and lists more of the outside services Bloom relies on. See Legal Changes for the details.
- **Fixed** — only signing in or adding a passkey counted as activity, so an account in daily use could be warned and then archived as inactive. Any use of Bloom while signed in now counts.
- **Fixed** — refreshing Connected accounts, or returning to it after approving Bloom on Mastodon, could show an error page.
- **Fixed** — an account could still drop out of your feed if Mastodon or Bluesky was briefly unavailable or slow to respond. Bloom now waits a moment and tries again, and your other accounts carry on in the meantime.
- **Fixed** — posts on the front page could slide underneath the Sign up and Log in buttons, and posts with images stayed on screen for twice as long as they should.
- **Fixed** — some automated posts showed raw HTML such as `<p>` tags in their text.

## 2026-11-29 — Milestone 1.17

- **Fixed** — the daily check that warns people about inactive accounts, and later archives them, wasn't running. It now does.

## 2026-10-11 — Milestone 1.16

Behind-the-scenes work only, with nothing new to see in Bloom.

### 2026-11-13 — Milestone 1.16.8

- **Fixed** — if the passkey check failed or was cancelled when you disconnected an account, nothing seemed to happen. Bloom now says what went wrong.

## 2026-08-18 — Milestone 1.15

Includes the changes released in 1.13 and 1.14.

- **Faster feed startup** — the feed page now shows a loading spinner immediately and streams in posts from each connected account as they arrive, instead of waiting for every account (or the slowest one) before showing anything.
- **Reduce Motion preference** — a new toggle in Feed settings swaps the tilt/spiral/arc word-reveal animations and zoom/blur crossfade between posts for simple fades, for anyone sensitive to motion.
- **Flowing threads** — a back-and-forth conversation between two people, not just a single author's self-reply chain, now plays as one connected thread instead of each reply appearing as a separate, out-of-order post.
- **Independent per-paragraph highlights** — multi-paragraph posts now highlight a standout word in each paragraph as it's revealed, instead of picking one highlight for the whole post upfront.
- **Image thumbnail in reply previews** — the box previewing what you're replying to now shows a thumbnail if the parent post had an image attached, instead of looking identical to a reply to a plain text post.
- **Fixed** — a temporary network hiccup on one connected account could silently and permanently drop it from your feed for the rest of the session. Failed fetches now retry automatically, with a brief "retrying…" notice if an account is having trouble.
- **Fixed** — custom `:emoji:` in a quoted or replied-to author's display name showed as literal text instead of the emoji image.
- **Fixed** — a rare crash before the app finished loading showed a blank white page instead of an error message.

### 2026-08-20 — Milestone 1.15.1

- **Fixed** — a post you'd revealed from behind a content warning was hidden again when it appeared as the replied-to post later in the same thread.

### 2026-10-10 — Milestone 1.15.7

- **Always show a type of content warning** — when a post is hidden behind a content warning, you can now choose "Always" as well as "Show anyway". It adds that type of warning to the ones you always show in Feed settings.
- **Link cards in quoted and replied-to posts** — the box previewing a quoted or replied-to post now shows its link card. Before, a post that was only a link showed up as an empty box.

## 2026-08-02 — Milestone 1.12

- **Conversation threads play as one story** — a self-reply chain (a "tweetstorm") from the same author now plays as a single sequential group with its own progress indicator, instead of each reply surfacing as a separate, out-of-order feed item.
- **Debug queue panel is now user-facing** — the post queue is available to everyone as a slide-in panel from the feed chrome, showing upcoming posts with content-warning indicators and tap-to-jump navigation.
- **Help bubbles** — one-time dismissible tips point out useful functionality the first time it's relevant, starting with a tip about managing content warnings in Feed settings.
- **Version banner** — the build version shows top-right in the feed on non-production environments.
- **Pause indicator** — a red border appears around the feed while playback is paused.
- **Fixed** — the multi-image progress indicator filled in the wrong direction; completed images now stay full, the active image fills up as it plays, and upcoming images start empty.

## 2026-07-27 — Milestone 1.11

- **Stay signed in for 14 days** — sessions used to time out after 120 minutes idle, forcing a re-login after your machine slept for a couple of hours. Bloom now keeps you signed in for up to 14 days.
- **Passkey confirmation for sensitive actions** — with longer sessions, editing your profile or email, disconnecting a social account, deleting your account, or adding/removing a passkey now asks for a fresh passkey tap first.

## 2026-07-20 — Milestone 1.10

- **Public feed source badge** — posts from a public Mastodon timeline, a Bluesky algorithmic feed, or the front page now show "[icon] Provider — Feed Name" in the top-left badge instead of a blank or misleading account handle.
- **YouTube link previews** — links to a YouTube video now show a thumbnail with a play-button overlay instead of the generic favicon/title card.
- **Gravatar profile icon** — your Bloom sidebar profile icon now uses your Gravatar image (based on your account email), falling back to your initials if you don't have one.
- **Content warnings stay visible after you accept them** — previously, accepting a content warning hid all trace that the post had been flagged. Now a warning icon and label stay next to the author's name, on the original post and on any quoted or replied-to post it carries.
- **Content warning whitelist** — in Feed settings, choose specific warning types (adult content, graphic media, self-harm & threats, or general warnings) to always show without the blur overlay.
- **Richer link previews** — generic URL preview cards now show the linked page's description and preview image when the source platform provides one, alongside the existing title and favicon.

### 2026-07-22 — Milestone 1.10.1

- **Bluesky feed picker** — adding an algorithmic feed no longer means pasting a raw feed URL from bsky.app. A dedicated page lets you browse popular feeds or search by name, with pasting a feed URL still available as a fallback. The feed's real registered name (rather than a guess based on its URL) now shows on the source badge and in Connected accounts.

## 2026-07-19 — Milestone 1.9

- **Mention chips** graduated out of beta — @-mentions in posts appear as interactive avatar chips linking to the mentioned account, now enabled for everyone.
- **Account archival** — accounts inactive for an extended period are warned by email, then archived ("tombstoned") if inactivity continues. Signing in again after archival shows a recovery screen to restore the account or permanently delete it.
- **Fixed** — the public front page could show posts with a content warning or flagged sensitive media to signed-out visitors. These are now filtered out.

## 2026-07-18 — Milestone 1.8

- **Poll results** — posts with a Mastodon poll show live results: option bars with vote counts and percentages, total votes, open/closed status, and your own vote highlighted. Voting itself still happens on Mastodon via a "Vote →" link. Bluesky has no native poll concept, so Bluesky posts are unaffected.
- **Fixed** — boosted posts were exempt from your feed's age cutoff entirely, so a years-old post could always resurface via a recent boost. Boosts are now filtered by when they were boosted, not the original post's age.
- **Fixed** — quote, reply, and link preview cards in image posts left empty space instead of filling the card width.

## 2026-07-05 — Milestone 1.6

- **Content warning overlays** — posts with Bluesky or Mastodon moderation labels show a content warning before revealing the post. The overlay identifies the label type and whether it was applied by the author or a moderation service. Dismissing a warning for an author applies for the rest of your session.
- **Image carousel** — posts with multiple images display a full-screen carousel with navigation and a progress indicator.
- **Feed sidebar** — a sidebar panel shows post metadata and context while reading.
- **Mention chips** — @-mentions in posts appear as interactive avatar chips.
- **Keyboard shortcuts** — vim-style shortcuts: `j`/`k` to navigate posts, `?` to view all shortcuts.
- **Public feeds** — support for Mastodon public timelines and Bluesky custom feeds alongside home timelines.
- **Matomo analytics** — privacy-respecting analytics to help improve the product.

## 2026-06-01 — Milestone 1.5

- **User roles** — admin, beta tester, and subscriber roles with gated feature access.
- **Sidebar navigation redesign** — cleaner navigation layout.

## 2026-05-01 — Milestone 1.0

- **Passkey authentication** — passwordless sign-in using WebAuthn passkeys, with email-based recovery.
- **Multiple social accounts** — connect multiple Mastodon and Bluesky accounts to a single Bloom account.
- **Full-screen feed** — immersive, distraction-free reading experience with no infinite scroll.
- **Mastodon and Bluesky support** — home timelines from both platforms aggregated into one feed.
