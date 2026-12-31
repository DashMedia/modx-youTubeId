<?php
/* The tags to try and what each must give. "was" is what the last published version gave, where that differed. */
return array(
    'prepare' => function ($modx, $site) {
        $tv = $modx->newObject('modTemplateVar');
        $tv->fromArray(array('name' => 'video', 'type' => 'text', 'default_text' => 'https://www.youtube.com/shorts/dQw4w9WgXcQ?feature=share'));
        $tv->save();
        $page = $modx->newObject('modResource');
        $page->fromArray(array('pagetitle' => 'Video', 'alias' => 'video', 'published' => 1, 'template' => 1, 'context_key' => 'web', 'content' => '<i>[[*video:getYouTubeId]]</i>'));
        $page->save();
        $link = $modx->newObject('modTemplateVarTemplate');
        $link->fromArray(array('tmplvarid' => $tv->get('id'), 'templateid' => 1), '', true, true);
        $link->save();
        return array('page' => $page->get('id'));
    },
    'cases' => function ($ids) {
        $id = 'dQw4w9WgXcQ';
        $odd = '_-w4w9WgX-_';
        $snippet = function ($link) {
            return "[[!getYouTubeId? &input=`{$link}`]]";
        };
        $cases = array(
            'as an output modifier' => array('tag' => '[[+url:getYouTubeId]]', 'placeholders' => array('url' => "https://www.youtube.com/watch?v={$id}"), 'expect' => $id),
            'an output modifier on a TV' => array('tag' => '[[*video:getYouTubeId]]', 'page' => $ids['page'], 'expect' => $id, 'was' => "https://www.youtube.com/shorts/{$id}?feature=share"),
            'an output modifier leaves other links alone' => array('tag' => '[[+url:getYouTubeId]]', 'placeholders' => array('url' => 'https://vimeo.com/76979871'), 'expect' => 'https://vimeo.com/76979871'),
            'an output modifier leaves an ID alone' => array('tag' => '[[+url:getYouTubeId]]', 'placeholders' => array('url' => $id), 'expect' => $id),
            'an output modifier on a blank' => array('tag' => '[[+url:getYouTubeId]]', 'placeholders' => array('url' => ''), 'expect' => ''),
            'an output modifier on a no-cookie playlist' => array('tag' => '[[+url:getYouTubeId]]', 'placeholders' => array('url' => 'https://www.youtube-nocookie.com/embed/videoseries?list=PL1'), 'expect' => 'https://www.youtube-nocookie.com/embed/videoseries?list=PL1'),
            'twice in one page' => array('tag' => $snippet("https://youtu.be/{$id}") . ' ' . $snippet("https://youtu.be/{$odd}"), 'expect' => "{$id} {$odd}"),
            'no input' => array('tag' => '[[!getYouTubeId]]', 'expect' => ''),
            'zero' => array('tag' => $snippet('0'), 'expect' => ''),
        );
        $same = array( // recognised before, or never
            "https://www.youtube.com/watch?v={$id}" => $id,
            "http://www.youtube.com/watch?v={$id}" => $id,
            "https://youtube.com/watch?v={$odd}" => $odd,
            "www.youtube.com/watch?v={$id}" => $id,
            "youtube.com/watch?v={$id}" => $id,
            "https://www.youtube.com/watch?v={$id}&t=42s" => $id,
            "https://www.youtube.com/watch?v={$id}&list=PL1&index=2" => $id,
            "https://www.youtube.com/watch?app=desktop&v={$id}" => $id,
            "https://www.youtube.com/watch?list=PL1&index=2&v={$id}&t=42s" => $id,
            "https://www.youtube.com/watch?v={$id}&v={$odd}" => $id,
            "https://www.youtube.com/watch?a=1&v={$id}&v={$odd}" => $odd,
            "https://www.youtube.com/watch?v={$id}#t=42" => $id,
            "https://youtu.be/{$id}" => $id,
            "youtu.be/{$id}?si=abc&t=42" => $id,
            "https://www.youtube.com/embed/{$id}" => $id,
            "https://www.youtube.com/embed/{$id}?rel=0&start=5" => $id,
            "https://www.youtube.com/v/{$id}?fs=1" => $id,
            "https://www.youtube.com/embed/videoseries?list=PL1" => 'videoseries',
            "https://youtu.be/{$id}extra" => $id,
            $id => '',
            'https://www.youtube.com/watch?v=short' => '',
            'https://www.youtube.com/watch?list=PL1' => '',
            'https://www.youtube.com/@somebody' => '',
            'https://www.youtube.com/channel/UCuAXFkgsw1L7xaCfnd5JJOw' => '',
            'https://www.youtube.com/shorts/' => '',
            'https://www.youtube.com/shorts/longer-than-an-id' => '',
            '//www.youtube.com/embed/live_stream?channel=UC1' => '',
            "https://example.com/watch?v={$id}" => '',
            "https://notyoutube.com/watch?v={$id}" => '',
            "https://example.com/?u=https://m.youtube.com/watch?v={$id}" => '',
            "ftp://youtube.com/watch?v={$id}" => '',
        );
        foreach ($same as $link => $expect) {
            $cases[$link] = array('tag' => $snippet($link), 'expect' => $expect);
        }
        $new = array(
            "https://www.youtube.com/shorts/{$id}",
            "https://youtube.com/shorts/{$id}?feature=share",
            "youtube.com/shorts/{$id}/",
            "https://www.youtube.com/live/{$id}",
            "https://www.youtube.com/live/{$id}?feature=share&t=42",
            "https://m.youtube.com/watch?v={$id}",
            "http://m.youtube.com/watch?app=m&v={$id}&t=42s",
            "m.youtube.com/watch?v={$id}",
            "https://m.youtube.com/shorts/{$id}",
            "https://m.youtube.com/live/{$id}",
            "https://music.youtube.com/watch?v={$id}&list=RD1",
            "https://music.youtube.com/watch?list=RD1&v={$id}",
            "https://www.youtube-nocookie.com/embed/{$id}",
            "https://youtube-nocookie.com/embed/{$id}?rel=0",
            "http://www.youtube-nocookie.com/v/{$id}",
            "//www.youtube.com/watch?v={$id}",
            "//www.youtube.com/embed/{$id}?rel=0",
            "//youtu.be/{$id}",
            "//www.youtube-nocookie.com/embed/{$id}",
        );
        foreach ($new as $link) {
            $cases[$link] = array('tag' => $snippet($link), 'expect' => $id, 'was' => '');
        }
        return $cases;
    },
    'pages' => function ($ids) {
        return array(
            'page with a Shorts link in a TV' => array('id' => $ids['page'], 'has' => array('<i>dQw4w9WgXcQ</i>'), 'was' => array('has' => array('<i>https://www.youtube.com/shorts/dQw4w9WgXcQ?feature=share</i>'))),
        );
    },
);
