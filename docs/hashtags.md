# Hashtags

How Bloom shows the hashtags in a post. The text rules are in `PostNormalizer::stripHashtags()` and the pills are drawn by `TextPost.tsx`.

## In the text

Hashtags are removed from a post's text only when they are clearly labels:

* a line made up only of hashtags
* a run of two or more at the end of the post
* a single one after the final sentence has ended, such as "Is it sunny? #weather"

Every other hashtag stays as written, because the sentence may need it. That includes a single one at the end with no punctuation before it, such as "I'm learning the #theremin".

## As pills

Every hashtag in a post is listed in its `hashtags` field, in lower case and without duplicates, whether or not it stays in the text. Text posts show these as pills beside the post, and the queue shows them under each entry.

| | Mastodon | Bluesky |
|---|---|---|
| Where the list comes from | The `tags` the server sends | Anything that looks like a hashtag in the post's text |
| Where a pill links to | The tag's page on the instance the post was fetched from | A Bluesky search for the tag |

## Where the treatment differs

| | Mastodon text | Bluesky text | Pills |
|---|---|---|---|
| Text post | Labels removed | Labels removed | Beside the post |
| Post with images or video | Labels removed | Labels removed | In the queue only |
| Replied-to or quoted post | Labels removed | All hashtags kept | None |

Because Bluesky's list comes from the text, it can include things that aren't hashtags, such as "#1" or the "#about" at the end of a URL.
