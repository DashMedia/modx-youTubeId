youTubeId

MODX output modifier and snippet to get the video ID from a YouTube link.

[[*TVyouTubeURL:getYouTubeId]]

It also works as a snippet:

[[getYouTubeId? &input=`https://youtu.be/dQw4w9WgXcQ`]]

Links it recognises:

- youtube.com/watch?v=ID, with any other parameters before or after v
- youtu.be/ID
- youtube.com/shorts/ID
- youtube.com/live/ID
- youtube.com/embed/ID
- youtube.com/v/ID

They can start with https://, http://, // or nothing, and the site can also be www.youtube.com, m.youtube.com, music.youtube.com or youtube-nocookie.com.

For anything else the snippet returns blank. MODX ignores a blank from an output modifier, so there the value comes out unchanged.

Playlist and channel embeds (youtube.com/embed/videoseries and youtube.com/embed/live_stream) have no video ID. The snippet gives back that word, as it always has.

Needs MODX 2.8.10 or newer, or MODX 3, and PHP 7.4 or newer.

AUTHOR: Jason Carney, DashMedia.com.au
