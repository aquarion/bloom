# Hashtags

How Bloom shows the hashtags in a post. The rules are in `PostNormalizer` (`stripHashtags()`, `mastodonHashtags()` and `blueskyHashtags()`), and the pills are drawn by `HashtagPills.tsx`. They are the same for Mastodon and Bluesky.

## What counts as a hashtag

Only what the network says is one: the `tags` a Mastodon server sends with the post, or the parts of the text that Bluesky marks as hashtags. Bloom doesn't look for `#` itself, so "#1" or the "#about" at the end of a URL isn't treated as a hashtag.

## In the text

Hashtags are removed from a post's text only when they are clearly labels:

* a line made up only of hashtags
* a run of two or more at the end of the post
* a single one after the final sentence has ended, such as "Is it sunny? #weather"

Every other hashtag stays as written, because the sentence may need it. That includes a single one at the end with no punctuation before it, such as "I'm learning the #theremin".

In the boxes that show a replied-to or quoted post, every hashtag stays in the text, because those boxes have no pills.

## As pills

Every hashtag in a post gets a pill, in lower case and without duplicates, whether or not it stays in the text.

* **Text posts:** beside the text.
* **Posts with images or video:** under the caption. The front page shows only the first row, to save space.
* **Posts with only a link, poll, reply or quote:** underneath.
* **The queue:** under each entry.

Except in the queue, a pill is a link. Mastodon pills go to the tag's page on the instance the post was fetched from, and Bluesky pills go to a Bluesky search for the tag.
