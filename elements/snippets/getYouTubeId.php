<?php
/**
 * @name getYouTubeId
 * @description Returns the video ID from a YouTube link
 *
 * eg: [[*TVyouTubeURL:getYouTubeId]]
 *
 * Created by Jason Carney (DashMedia.com.au) for use
 * as a simple output modifier for MODX, all credit for
 * RegEx String goes to the community at StackOverflow.com
 *
 * @package youTubeId
 */
/**
 * @var string $input   - youtube URL to video
 * 
 * @returns string      - youTube ID
 */
if(!empty($input)){
    $patterns = array(
        '#^(?:https?://)?(?:www\.)?(?:youtu\.be/|youtube\.com(?:/embed/|/v/|/watch\?v=|/watch\?.+&v=))([\w-]{11})(?:.+)?$#x',
        // Shorts, live, mobile, music and no-cookie links, and any that start with //
        // A playlist (embed/videoseries) or a channel's live stream (embed/live_stream) has no video ID
        '#^(?:(?:https?:)?//)?(?:(?:www|m|music)\.)?(?:youtu\.be/|youtube(?:-nocookie)?\.com/(?:embed/|v/|shorts/|live/|watch\?(?:.+&)?v=))(?!videoseries|live_stream)([\w-]{11})(?![\w-]).*$#',
    );
    foreach($patterns as $pattern){
        if(preg_match($pattern, $input, $matches)){
            return $matches[1];
        }
    }
    return false;
}
