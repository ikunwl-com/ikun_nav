<?php
/**
 * Vditor 编辑器插件
 * 通过 article_editor_after 钩子注入 Vditor CSS/JS 配置，
 * JS 初始化逻辑分离到 assets/init.js 以规避 heredoc 编码问题。
 */

if (!defined('APP_VERSION') || !class_exists('Database')) {
    die('Forbidden');
}

if (Plugin::isEnabled('vditor')) {

    Plugin::registerHook('article_editor_after', function () {
        $cdnUrl      = Plugin::config('vditor', 'cdn', '/plugins/vditor/assets');
        // 编辑模式（后台可配置）：wysiwyg/ir/sv 均以 Markdown 为内部模型，
        // 保存时统一经 getHTML() 转成 HTML 存储，与文章插件 HTML 存储模型一致。
        $mode        = Plugin::config('vditor', 'mode', 'wysiwyg');
        if (!in_array($mode, ['wysiwyg', 'ir', 'sv'], true)) {
            $mode = 'wysiwyg';
        }
        $height      = (int)Plugin::config('vditor', 'height', 500);
        $placeholder = Plugin::config('vditor', 'placeholder', '开始你的创作...');

        $toolbar = [
            'headings', 'bold', 'italic', 'strike', '|',
            'line', 'quote', 'list', 'ordered-list', 'check', 'outdent', 'indent', '|',
            'code', 'inline-code', 'upload', 'link', 'table', '|',
            'emoji', 'undo', 'redo', '|',
            'edit-mode', 'preview', 'fullscreen',
        ];

        $customToolbarJson = Plugin::config('vditor', 'toolbar_custom', '');
        if ($customToolbarJson) {
            $decoded = json_decode($customToolbarJson, true);
            if (is_array($decoded)) {
                $toolbar = $decoded;
            }
        }

        // 254 个 Unicode emoji。以 \uXXXX 转义书写便于阅读；
        // PHP 单引号字符串不会解析 \uXXXX，下方在运行时统一解码为真实字符。
        $emojiMap = [
            'happy'     => '\uD83D\uDE00',   'smile'     => '\uD83D\uDE0A',
            'laugh'     => '\uD83D\uDE02',   'rofl'      => '\uD83E\uDD23',
            'cry'       => '\uD83D\uDE2D',   'sad'       => '\uD83D\uDE14',
            'angry'     => '\uD83D\uDE21',   'cool'      => '\uD83D\uDE0E',
            'think'     => '\uD83E\uDD14',   'love'      => '\uD83E\uDD70',
            'kiss'      => '\uD83D\uDE18',   'sleep'     => '\uD83D\uDE34',
            'wink'      => '\uD83D\uDE09',   'dizzy'     => '\uD83D\uDE15',
            'party'     => '\uD83E\uDD73',   'good'      => '\uD83D\uDC4D',
            'bad'       => '\uD83D\uDC4E',   'clap'      => '\uD83D\uDC4F',
            'pray'      => '\uD83D\uDE4F',   'ok'        => '\uD83D\uDC4C',
            'strong'    => '\uD83D\uDCAA',   'heart'     => '\u2764\uFE0F',
            'fire'      => '\uD83D\uDD25',   'star'      => '\u2B50',
            'gift'      => '\uD83C\uDF81',   'rose'      => '\uD83C\uDF39',
            'cake'      => '\uD83C\uDF82',   'beer'      => '\uD83C\uDF7A',
            'coffee'    => '\u2615',         'pizza'     => '\uD83C\uDF55',
            'rocket'    => '\uD83D\uDE80',   'bulb'      => '\uD83D\uDCA1',
            'sweat'     => '\uD83D\uDE13',   'shock'     => '\uD83D\uDE31',
            'tongue'    => '\uD83D\uDE1C',   'sad2'      => '\uD83D\uDE1E',
            'cute'      => '\uD83E\uDD7A',   'money'     => '\uD83E\uDD11',
            'blow'      => '\uD83D\uDE1A',   'nerd'      => '\uD83E\uDD13',
            'peace'     => '\u270C\uFE0F',    'fear'      => '\uD83D\uDE28',
            'surprise'  => '\uD83D\uDE32',   'hug'       => '\uD83E\uDD17',
            'smirk'     => '\uD83D\uDE0F',   'facepalm'  => '\uD83E\uDD26',
            'yawn'      => '\uD83E\uDD71',   'vomit'     => '\uD83E\uDD22',
            'zzz'       => '\uD83D\uDCA4',   'eye_roll'  => '\uD83D\uDE44',
            'mind_blown'=> '\uD83E\uDD2F',   'nausea'    => '\uD83E\uDD22',
            'confused'  => '\uD83D\uDE15',   'confounded'=> '\uD83D\uDE16',
            'relieved'  => '\uD83D\uDE0C',   'wave'      => '\uD83D\uDC4B',
            'point'     => '\uD83D\uDC49',   'thumbsdown'=> '\uD83D\uDC4E',
            'fist'      => '\u270A',         'victory'   => '\u270C\uFE0F',
            'crossed'   => '\uD83E\uDD1E',   'raised'    => '\uD83D\uDE4C',
            'folded'    => '\uD83E\uDD32',   'salute'    => '\uD83E\uDEE1',
            'ear'       => '\uD83D\uDC42',   'eyes'      => '\uD83D\uDC40',
            'nose'      => '\uD83D\uDC43',   'mouth'     => '\uD83D\uDC44',
            'brain'     => '\uD83E\uDDE0',   'handshake' => '\uD83E\uDD1D',
            'muscle'    => '\uD83D\uDCAA',   'leg'       => '\uD83E\uDDB5',
            'foot'      => '\uD83E\uDDB6',   'bone'      => '\uD83E\uDDB4',
            'tongue2'   => '\uD83D\uDC45',   'biceps'    => '\uD83D\uDCAA',
            'clenched'  => '\u270A',         'index'     => '\u261D\uFE0F',
            'pinch'     => '\uD83E\uDD0C',   'heart2'    => '\uD83D\uDC99',
            'heart3'    => '\uD83D\uDC9A',   'heart4'    => '\uD83D\uDC9B',
            'heart5'    => '\uD83D\uDDA4',   'sparkle'   => '\u2728',
            'hundred'   => '\uD83D\uDCAF',   'poop'      => '\uD83D\uDCA9',
            'ghost'     => '\uD83D\uDC7B',   'skull'     => '\uD83D\uDC80',
            'alien'     => '\uD83D\uDC7D',   'robot'     => '\uD83E\uDD16',
            'clown'     => '\uD83E\uDD21',   'ogre'      => '\uD83D\uDC79',
            'goblin'    => '\uD83D\uDC7A',   'genie'     => '\uD83E\uDDDE',
            'zombie'    => '\uD83E\uDDDF',   'vampire'   => '\uD83E\uDDDB',
            'mermaid'   => '\uD83E\uDDDC',   'fairy'     => '\uD83E\uDDA0',
            'angel'     => '\uD83D\uDC7C',   'devil'     => '\uD83D\uDE08',
            'dog'       => '\uD83D\uDC36',   'cat'       => '\uD83D\uDC31',
            'mouse'     => '\uD83D\uDC2D',   'hamster'   => '\uD83D\uDC39',
            'rabbit'    => '\uD83D\uDC30',   'fox'       => '\uD83E\uDD8A',
            'bear'      => '\uD83D\uDC3B',   'panda'     => '\uD83D\uDC3C',
            'koala'     => '\uD83D\uDC28',   'tiger'     => '\uD83D\uDC2F',
            'lion'      => '\uD83E\uDD81',   'cow'       => '\uD83D\uDC04',
            'pig'       => '\uD83D\uDC37',   'frog'      => '\uD83D\uDC38',
            'monkey'    => '\uD83D\uDC12',   'chicken'   => '\uD83D\uDC14',
            'penguin'   => '\uD83D\uDC27',   'bird'      => '\uD83D\uDC26',
            'eagle'     => '\uD83E\uDD85',   'duck'      => '\uD83E\uDD86',
            'owl'       => '\uD83E\uDD89',   'bat'       => '\uD83E\uDD87',
            'wolf'      => '\uD83D\uDC3A',   'boar'      => '\uD83D\uDC17',
            'horse'     => '\uD83D\uDC34',   'unicorn'   => '\uD83E\uDD84',
            'bee'       => '\uD83D\uDC1D',   'butterfly' => '\uD83E\uDD8B',
            'snail'     => '\uD83D\uDC0C',   'bug'       => '\uD83D\uDC1B',
            'ant'       => '\uD83D\uDC1C',   'spider'    => '\uD83D\uDD77\uFE0F',
            'scorpion'  => '\uD83E\uDD82',   'crab'      => '\uD83E\uDD80',
            'lobster'   => '\uD83E\uDD9E',   'shrimp'    => '\uD83E\uDD90',
            'squid'     => '\uD83E\uDD91',   'octopus'   => '\uD83D\uDC19',
            'turtle'    => '\uD83D\uDC22',   'fish'      => '\uD83D\uDC1F',
            'whale'     => '\uD83D\uDC0B',   'dolphin'   => '\uD83D\uDC2C',
            'shark'     => '\uD83E\uDD88',   'crocodile' => '\uD83D\uDC0A',
            'camel'     => '\uD83D\uDC2B',   'elephant'  => '\uD83D\uDC18',
            'rhino'     => '\uD83E\uDD8F',   'hippo'     => '\uD83E\uDD9B',
            'giraffe'   => '\uD83E\uDD92',   'zebra'     => '\uD83E\uDD93',
            'deer'      => '\uD83E\uDD8C',   'gorilla'   => '\uD83E\uDD8D',
            'monkey2'   => '\uD83D\uDC35',   'orangutan' => '\uD83E\uDDDA',
            'sloth'     => '\uD83E\uDDA5',   'otter'     => '\uD83E\uDDA6',
            'skunk'     => '\uD83E\uDDA8',   'kangaroo'  => '\uD83E\uDD98',
            'badger'    => '\uD83E\uDDA1',   'swan'      => '\uD83E\uDDA2',
            'peacock'   => '\uD83E\uDD9A',   'parrot'    => '\uD83E\uDD9C',
            'flamingo'  => '\uD83E\uDDA9',   'dodo'      => '\uD83E\uDDA4',
            'beaver'    => '\uD83E\uDDAB',   'bison'     => '\uD83E\uDDAC',
            'seal'      => '\uD83E\uDDAD',   'guide_dog' => '\uD83E\uDDAE',
            'probing_cane'=> '\uD83E\uDDAF', 'wheelchair'=> '\u267F',
            'sun'       => '\u2600\uFE0F',   'cloud'     => '\u2601\uFE0F',
            'rain'      => '\uD83C\uDF27\uFE0F','snow'      => '\u2744\uFE0F',
            'lightning' => '\u26A1',         'tornado'   => '\uD83C\uDF2A\uFE0F',
            'fog'       => '\uD83C\uDF2B\uFE0F','wind'      => '\uD83C\uDF2C\uFE0F',
            'droplet'   => '\uD83D\uDCA7',   'ocean'     => '\uD83C\uDF0A',
            'fire2'     => '\uD83D\uDD25',   'snowman'   => '\u26C4',
            'comet'     => '\u2604\uFE0F',   'star2'     => '\u2B50',
            'glowing_star'=> '\uD83C\uDF1F', 'moon'      => '\uD83C\uDF19',
            'sunrise'   => '\uD83C\uDF05',   'sunset'    => '\uD83C\uDF06',
            'rainbow'   => '\uD83C\uDF08',   'mountain'  => '\u26F0\uFE0F',
            'volcano'   => '\uD83C\uDF0B',   'desert'    => '\uD83C\uDFDC\uFE0F',
            'island'    => '\uD83C\uDFDD\uFE0F','beach'     => '\uD83C\uDFD6\uFE0F',
            'camping'   => '\u26FA',         'tent2'     => '\u26FA',
            'foggy'     => '\uD83C\uDF01',   'night_stars'=> '\uD83C\uDF03',
            'city'      => '\uD83C\uDFD9\uFE0F','city2'     => '\uD83C\uDFD9\uFE0F',
            'bridge_at_night'=> '\uD83C\uDF09','milky_way' => '\uD83C\uDF0C',
            'globe'     => '\uD83C\uDF0D',   'world_map' => '\uD83D\uDDFA\uFE0F',
            'japan'     => '\uD83D\uDDFE',   'compass'   => '\uD83E\uDDED',
            'map'       => '\uD83D\uDDFA\uFE0F','watch'     => '\u231A',
            'phone'     => '\uD83D\uDCF1',   'computer'  => '\uD83D\uDCBB',
            'keyboard'  => '\u2328\uFE0F',   'mouse2'    => '\uD83D\uDDB1\uFE0F',
            'trackball' => '\uD83D\uDDB2\uFE0F','printer'   => '\uD83D\uDDA8\uFE0F',
            'battery'   => '\uD83D\uDD0B',   'plug'      => '\uD83D\uDD0C',
            'bulb2'     => '\uD83D\uDCA1',   'flashlight'=> '\uD83D\uDD26',
            'book'      => '\uD83D\uDCDA',   'books'     => '\uD83D\uDCDA',
            'notebook'  => '\uD83D\uDCD4',   'scroll'    => '\uD83D\uDCDC',
            'page'      => '\uD83D\uDCF0',   'newspaper' => '\uD83D\uDCF0',
            'bookmark'  => '\uD83D\uDD16',   'label'     => '\uD83C\uDFF7\uFE0F',
            'money_bag' => '\uD83D\uDCB0',   'credit_card'=> '\uD83D\uDCB3',
            'receipt'   => '\uD83E\uDDFE',   'chart'     => '\uD83D\uDCC8',
            'chart_down'=> '\uD83D\uDCC9',   'bar_chart' => '\uD83D\uDCCA',
            'clipboard' => '\uD83D\uDCCB',   'pushpin'   => '\uD83D\uDCCC',
            'round_pushpin'=> '\uD83D\uDCCD','paperclip' => '\uD83D\uDCCE',
            'linked_paperclips'=> '\uD83D\uDD87\uFE0F','straight_ruler'=> '\uD83D\uDCCF',
            'triangular_ruler'=> '\uD83D\uDCD0','scissors'  => '\u2702\uFE0F',
            'memo'      => '\uD83D\uDCDD',   'pencil2'   => '\u270F',
            'pen'       => '\uD83D\uDD8A\uFE0F','fountain_pen'=> '\uD83D\uDD8B\uFE0F',
            'paintbrush'=> '\uD83D\uDD8C\uFE0F','crayon'    => '\uD83D\uDD8D\uFE0F',
            'magnify'   => '\uD83D\uDD0D',   'magnify_left'=> '\uD83D\uDD0E',
            'lock'      => '\uD83D\uDD12',   'unlock'    => '\uD83D\uDD13',
            'key'       => '\uD83D\uDD11',   'hammer'    => '\uD83D\uDD28',
            'axe'       => '\uD83E\uDE93',   'pick'      => '\u26CF\uFE0F',
            'hammer_pick'=> '\u2692\uFE0F',  'tools'     => '\uD83D\uDEE0\uFE0F',
            'dagger'    => '\uD83D\uDDE1\uFE0F','crossed_swords'=> '\u2694\uFE0F',
            'bomb'      => '\uD83D\uDCA3',   'shield'    => '\uD83D\uDEE1\uFE0F',
            'cigarette' => '\uD83D\uDEAC',   'coffin'    => '\u26B0\uFE0F',
            'urn'       => '\u26B1\uFE0F',   'amphora'   => '\uD83C\uDFFA',
            'crystal_ball'=> '\uD83D\uDD2E', 'prayer_beads'=> '\uD83D\uDCFF',
            'nazar'     => '\uD83E\uDDFF',   'barber'    => '\uD83D\uDC88',
            'alembic'   => '\u2697\uFE0F',   'telescope' => '\uD83D\uDD2D',
            'microscope'=> '\uD83D\uDD2C',   'hole'      => '\uD83D\uDD73\uFE0F',
            'cigarette2'=> '\uD83D\uDEAD',   'medical_symbol'=> '\u2695\uFE0F',
            'recycle2'  => '\u267B\uFE0F',   'fleur_de_lis'=> '\u269C\uFE0F',
            'trident'   => '\uD83D\uDD31',   'name_badge'=> '\uD83D\uDCDB',
            'beginner'  => '\uD83D\uDD30',   'white_check'=> '\u2705',
            'ballot_box'=> '\u2611\uFE0F',   'heavy_check'=> '\u2714\uFE0F',
            'x'         => '\u274C',         'o'         => '\u2B55',
            'question2' => '\u2753',         'exclamation2'=> '\u2757',
            'wavy_dash' => '\u3030\uFE0F',   'part_alternation'=> '\u303D\uFE0F',
            'eight_spoked'=> '\u2733\uFE0F',  'eight_pointed'=> '\u2734\uFE0F',
            'sparkle_heart'=> '\uD83D\uDC96', 'twisted'   => '\uD83D\uDC9E',
            'four_leaf' => '\uD83C\uDF40',   'shamrock'  => '\u2618\uFE0F',
            'clover'    => '\uD83C\uDF40',   'maple_leaf'=> '\uD83C\uDF41',
            'fallen_leaf'=> '\uD83C\uDF42',  'leaves'    => '\uD83C\uDF43',
            'empty_nest'=> '\uD83E\uDEB9',   'nest_eggs' => '\uD83E\uDEBA',
            'grape'     => '\uD83C\uDF47',   'melon'     => '\uD83C\uDF48',
            'watermelon'=> '\uD83C\uDF49',   'tangerine' => '\uD83C\uDF4A',
            'lemon'     => '\uD83C\uDF4B',   'banana'    => '\uD83C\uDF4C',
            'pineapple' => '\uD83C\uDF4D',   'mango'     => '\uD83E\uDD6D',
            'apple'     => '\uD83C\uDF4E',   'green_apple'=> '\uD83C\uDF4F',
            'pear'      => '\uD83C\uDF50',   'peach'     => '\uD83C\uDF51',
            'cherries'  => '\uD83C\uDF52',   'strawberry'=> '\uD83C\uDF53',
            'blueberries'=> '\uD83E\uDED0',  'kiwi'      => '\uD83E\uDD5D',
            'tomato'    => '\uD83C\uDF45',   'olive'     => '\uD83E\uDED2',
            'coconut'   => '\uD83E\uDD65',   'avocado'   => '\uD83E\uDD51',
            'eggplant'  => '\uD83C\uDF46',   'potato'    => '\uD83E\uDD54',
            'carrot'    => '\uD83E\uDD55',   'corn'      => '\uD83C\uDF3D',
            'hot_pepper'=> '\uD83C\uDF36\uFE0F','bell_pepper'=> '\uD83E\uDED1',
            'cucumber'  => '\uD83E\uDD52',   'leafy_green'=> '\uD83E\uDD6C',
            'broccoli'  => '\uD83E\uDD66',   'garlic'    => '\uD83E\uDDC4',
            'onion'     => '\uD83E\uDDC5',   'mushroom'  => '\uD83C\uDF44',
            'peanuts'   => '\uD83E\uDD5C',   'beans'     => '\uD83E\uDED8',
            'chestnut'  => '\uD83C\uDF30',   'bread'     => '\uD83C\uDF5E',
            'croissant' => '\uD83E\uDD50',   'baguette'  => '\uD83E\uDD56',
            'flatbread' => '\uD83E\uDED3',   'pretzel'   => '\uD83E\uDD68',
            'bagel'     => '\uD83E\uDD6F',   'pancakes'  => '\uD83E\uDD5E',
            'waffle'    => '\uD83E\uDDC7',   'cheese'    => '\uD83E\uDDC0',
            'meat'      => '\uD83E\uDD69',   'poultry_leg'=> '\uD83C\uDF57',
            'cut_of_meat'=> '\uD83E\uDD69',  'bacon'     => '\uD83E\uDD53',
            'hamburger' => '\uD83C\uDF54',   'fries'     => '\uD83C\uDF5F',
            'pizza2'    => '\uD83C\uDF55',   'hotdog'    => '\uD83C\uDF2D',
            'sandwich'  => '\uD83E\uDD6A',   'taco'      => '\uD83C\uDF2E',
            'burrito'   => '\uD83C\uDF2F',   'tamale'    => '\uD83E\uDED4',
            'stuffed_flatbread'=> '\uD83E\uDD6D','falafel'   => '\uD83E\uDDC6',
            'egg'       => '\uD83E\uDD5A',   'cooking'   => '\uD83C\uDF73',
            'shallow_pan'=> '\uD83E\uDD58',  'fondue'    => '\uD83E\uDED5',
            'bowl_spoon'=> '\uD83E\uDD63',   'salad'     => '\uD83E\uDD57',
            'canned_food'=> '\uD83E\uDD6B',  'bento'     => '\uD83C\uDF71',
            'rice_cracker'=> '\uD83C\uDF58',  'rice_ball' => '\uD83C\uDF59',
            'rice'      => '\uD83C\uDF5A',   'curry'     => '\uD83C\uDF5B',
            'ramen'     => '\uD83C\uDF5C',   'spaghetti' => '\uD83C\uDF5D',
            'sweet_potato'=> '\uD83C\uDF60',  'oden'      => '\uD83C\uDF62',
            'sushi'     => '\uD83C\uDF63',   'fried_shrimp'=> '\uD83C\uDF64',
            'fish_cake' => '\uD83C\uDF65',   'moon_cake' => '\uD83E\uDD6E',
            'dango'     => '\uD83C\uDF61',   'dumpling'  => '\uD83E\uDD5F',
            'fortune_cookie'=> '\uD83E\uDD60', 'takeout_box'=> '\uD83E\uDD61',
            'crab2'     => '\uD83E\uDD80',   'lobster2'  => '\uD83E\uDD9E',
            'shrimp2'   => '\uD83E\uDD90',   'squid2'    => '\uD83E\uDD91',
            'oyster'    => '\uD83E\uDDAA',   'icecream'  => '\uD83C\uDF66',
            'shaved_ice'=> '\uD83C\uDF67',   'ice_cream' => '\uD83C\uDF68',
            'doughnut'  => '\uD83C\uDF69',   'cookie'    => '\uD83C\uDF6A',
            'birthday'  => '\uD83C\uDF82',   'cake2'     => '\uD83C\uDF70',
            'cupcake'   => '\uD83E\uDDC1',   'pie'       => '\uD83E\uDDC7',
            'chocolate' => '\uD83C\uDF6B',   'candy'     => '\uD83C\uDF6C',
            'lollipop'  => '\uD83C\uDF6D',   'custard'   => '\uD83C\uDF6E',
            'honey_pot' => '\uD83C\uDF6F',   'baby_bottle'=> '\uD83C\uDF7C',
            'glass_milk'=> '\uD83E\uDD5B',   'coffee2'   => '\u2615',
            'tea'       => '\uD83C\uDF75',   'sake'      => '\uD83C\uDF76',
            'champagne' => '\uD83C\uDF7E',   'wine'      => '\uD83C\uDF77',
            'cocktail'  => '\uD83C\uDF78',   'tropical_drink'=> '\uD83C\uDF79',
            'beer2'     => '\uD83C\uDF7A',   'beers'     => '\uD83C\uDF7B',
            'clinking_glasses'=> '\uD83E\uDD42','tumbler_glass'=> '\uD83E\uDD43',
            'cup_straw' => '\uD83E\uDDCB',   'bubble_tea'=> '\uD83E\uDDCB',
            'mate'      => '\uD83E\uDDC9',   'ice'       => '\uD83E\uDDCA',
            'basketball'=> '\uD83C\uDFC0',   'football'  => '\u26BD',
            'baseball'  => '\u26BE',         'softball'  => '\uD83E\uDD4E',
            'tennis'    => '\uD83C\uDFBE',   'volleyball'=> '\uD83C\uDFD0',
            'rugby'     => '\uD83C\uDFC9',   'ping_pong' => '\uD83C\uDFD3',
            'badminton' => '\uD83C\uDFF8',   'hockey'    => '\uD83C\uDFD2',
            'field_hockey'=> '\uD83C\uDFD1',  'lacrosse'  => '\uD83E\uDD4D',
            'cricket'   => '\uD83C\uDFCF',   'goal'      => '\uD83E\uDD45',
            'golf'      => '\u26F3',         'kite'      => '\uD83C\uDF80',
            'bow_arrow' => '\uD83C\uDFF9',   'fishing'   => '\uD83C\uDFA3',
            'diving_mask'=> '\uD83E\uDD3F',   'boxing'    => '\uD83E\uDD4A',
            'martial_arts'=> '\uD83E\uDD4B',  'running'   => '\uD83C\uDFC3',
            'skateboarding'=> '\uD83D\uDEF9',  'surfing'   => '\uD83C\uDFC4',
            'swimming'  => '\uD83C\uDFCA',   'basketball2'=> '\u26F9\uFE0F',
            'weightlifting'=> '\uD83C\uDFCB\uFE0F','gymnastics'=> '\uD83E\uDD38',
            'medal'     => '\uD83C\uDFC5',   'trophy'    => '\uD83C\uDFC6',
            'ticket'    => '\uD83C\uDFAB',   'dart'      => '\uD83C\uDFAF',
            'bowling'   => '\uD83C\uDFB3',   'car'       => '\uD83D\uDE97',
            'taxi'      => '\uD83D\uDE95',   'bus'       => '\uD83D\uDE8C',
            'train'     => '\uD83D\uDE86',   'plane'     => '\u2708\uFE0F',
            'rocket2'   => '\uD83D\uDE80',   'helicopter'=> '\uD83D\uDE81',
            'ship'      => '\uD83D\uDEA2',   'bike2'     => '\uD83D\uDEB2',
            'motor'     => '\uD83C\uDFCD\uFE0F','house'     => '\uD83C\uDFE0',
            'school'    => '\uD83C\uDFEB',   'hospital'  => '\uD83C\uDFE5',
            'bank'      => '\uD83C\uDFE6',   'hotel'     => '\uD83C\uDFE8',
            'church'    => '\u26EA',         'castle'    => '\uD83C\uDFF0',
            'bridge'    => '\uD83C\uDF09',   'tent'      => '\u26FA',
            'ferris'    => '\uD83C\uDFA1',   'check'     => '\u2705',
            'cross'     => '\u274C',         'warning'   => '\u26A0\uFE0F',
            'question'  => '\u2753',         'exclamation'=> '\u2757',
            'info'      => '\u2139\uFE0F',   'recycle'   => '\u267B\uFE0F',
            'infinity'  => '\u267E\uFE0F',   'copyright' => '\u00A9\uFE0F',
            'trademark' => '\u2122\uFE0F',   'hash'      => '#\uFE0F\u20E3',
            'asterisk'  => '*\uFE0F\u20E3',   'zero'      => '0\uFE0F\u20E3',
            'one'       => '1\uFE0F\u20E3', 'two'       => '2\uFE0F\u20E3',
            'three'     => '3\uFE0F\u20E3', 'four'      => '4\uFE0F\u20E3',
            'five'      => '5\uFE0F\u20E3', 'arrow'     => '\u27A1\uFE0F',
            'star3'     => '\uD83C\uDF1F',
        ];

        // 扫描插件目录下的图片表情
        $emojiDir = __DIR__ . '/assets/dist/images/emoji/';
        $emojiUrlBase = '/plugins/vditor/assets/dist/images/emoji/';
        if (is_dir($emojiDir)) {
            $files = glob($emojiDir . '*.{png,gif,jpg,jpeg,webp,svg}', GLOB_BRACE);
            if ($files) {
                foreach ($files as $file) {
                    $name = pathinfo($file, PATHINFO_FILENAME);
                    $emojiMap[$name] = $emojiUrlBase . basename($file);
                }
            }
        }

        // 运行时把 \uXXXX 转义解码为真实 Unicode 字符：
        // json_encode 之后页面中是单反斜杠的 JSON 转义（如 "\ud83d\ude00"），
        // 前端 JSON.parse 即得到真实 emoji；若直接输出字面反斜杠则会显示为乱码。
        $decodeUnicodeEscape = static function (string $value): string {
            if (strpos($value, '\\u') === false) {
                return $value;
            }
            $decoded = json_decode('"' . $value . '"', false);
            return is_string($decoded) ? $decoded : $value;
        };
        foreach ($emojiMap as $emojiName => $emojiValue) {
            $emojiMap[$emojiName] = $decodeUnicodeEscape($emojiValue);
        }

        $vditorConfig = [
            'cdn'         => $cdnUrl,
            'height'      => $height,
            'mode'        => $mode,
            'placeholder' => $placeholder,
            'cache'       => ['enable' => false],
            'counter'     => ['enable' => true, 'type' => 'markdown'],
            'toolbar'     => $toolbar,
            'hint'        => [
                'emoji'     => $emojiMap,
                'emojiPath' => '',
            ],
            'preview'     => [
                'hljs'     => ['enable' => false],
                'markdown' => ['toc' => true, 'mark' => true, 'autoSpace' => true],
                'math'     => ['engine' => ''],
            ],
        ];

        $configJson = json_encode($vditorConfig, JSON_HEX_TAG);

        $isLocal = (strpos($cdnUrl, '/') === 0 && strpos($cdnUrl, '//') !== 0);
        $verParam = $isLocal ? '?v=3.11.3-fix6' : '';

        echo '<link rel="stylesheet" href="' . Security::eAttr($cdnUrl) . '/dist/index.css' . $verParam . '">' . "\n";
        echo '<script src="' . Security::eAttr($cdnUrl) . '/dist/index.min.js' . $verParam . '"></script>' . "\n";

        // CSS 修复 + 内嵌配置 + 引用外部 init.js
        echo '<style>';
        echo '.vditor-toolbar__item .vditor-panel { max-width: 420px !important; min-width: 400px !important; }';
        echo '.vditor-emojis { max-height: 280px !important; overflow-y: auto !important; }';
        echo '.vditor-emojis::-webkit-scrollbar { display: block !important; width: 6px; }';
        echo '.vditor-emojis::-webkit-scrollbar-thumb { background: #ccc; border-radius: 3px; }';
        echo '</style>' . "\n";

        // 将配置 JSON 内嵌到页面，由 init.js 读取
        echo '<script id="vditor-config-data" type="application/json">';
        echo $configJson;
        echo '</script>' . "\n";

        // 引用外部 JS 文件（完全不含 PHP 插值，避免 heredoc 问题）
        echo '<script src="/plugins/vditor/assets/init.js?v=3.11.3-fix6"></script>' . "\n";
    });

}
