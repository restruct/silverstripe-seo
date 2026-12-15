<?php

namespace Restruct\SeoBrowser;

use SilverStripe\Assets\Folder;
use SilverStripe\Assets\Image;
use SilverStripe\CMS\Model\SiteTree;
use SilverStripe\SiteConfig\SiteConfig;

/**
 * BROWSER-TEST FIXTURE ONLY - the demo site behind the README screenshots
 * (tests/browser/screenshots/, see its README.md): a small, made-up ceramics studio with five
 * published pages, a site title, the organisation's contact details on Settings > SEO, and one
 * image. The content is written so the SEO checks have something to say on one page
 * ("Workshops": an image without alt text, a skipped heading level, a "click here" link and a
 * link to a page that does not exist) and little on the others.
 *
 * Never loaded by a real install: it lives under tests/browser/, which carries a _manifest_exclude
 * marker, and the browser runner copies it into a scratch host's app/ before the database build.
 * Extends SiteTree, not Page: the scratch host has no app Page class. SeoDemoPageController
 * renders the front end, since the scratch host has no theme.
 */
class SeoDemoPage extends SiteTree
{
    # Short table name: no namespaced default.
    private static $table_name = 'SeoDemoPage';

    private static $singular_name = 'Demo page';

    /** Folder in Files that holds the demo image. */
    public const FOLDER = 'Demo';

    /** The one demo image, drawn with GD in seedImage(). */
    public const IMAGE_FILENAME = self::FOLDER . '/studio-shelves.png';

    public function requireDefaultRecords()
    {
        parent::requireDefaultRecords();

        $image = $this->seedImage();
        $this->seedSiteConfig($image);

        # The pages a fresh install creates (Home, About Us, Contact Us) become demo pages with
        # demo content, so every page of the report renders the same way.
        $pages = [
            'home' => [
                'Title' => 'Home',
                'MetaTitle' => 'Handmade ceramics and pottery classes',
                'MetaDescription' => 'A small ceramics studio: handmade tableware, open studio hours and pottery workshops for beginners and regulars.',
                'Content' => '<p>We make tableware by hand, in small batches, and teach others to do the same.</p>'
                    . '<h2>Visit the studio</h2><p>The shop is open on Fridays and Saturdays. See <a href="[sitetree_link,id=%workshops%]">our workshops</a> or <a href="[sitetree_link,id=%contact-us%]">get in touch</a>.</p>',
            ],
            'about-us' => [
                'Title' => 'About us',
                'MetaDescription' => 'Who we are: two potters, one kiln and a shared workshop near the harbour, making tableware since 2015.',
                'Content' => '<p>Two potters, one kiln and a shared workshop near the harbour. We started making tableware for friends and never stopped.</p>'
                    . '<h2>How we work</h2><p>Every piece is thrown, trimmed and glazed by hand, and fired twice.</p>',
            ],
            'workshops' => [
                'Title' => 'Workshops',
                'MetaTitle' => 'Pottery workshops for beginners',
                # No meta description: the module derives one from the first paragraph.
                'Content' => '<p>Learn to throw on the wheel in four evenings. Small groups of six, all materials and two firings included, and you take home what you make.</p>'
                    . '<img src="%image%" width="640" height="360">'
                    . '<h2>What you will learn</h2><p>Centring, opening and pulling up a cylinder, then trimming and glazing your own pieces.</p>'
                    # Skips h3: a tip from the heading-structure check.
                    . '<h4>Dates and prices</h4><p>The next course starts in March. The full price list is on <a href="/prices-2024">last year\'s price page</a>.</p>'
                    . '<p>Questions about the course? <a href="[sitetree_link,id=%contact-us%]">Click here</a>.</p>',
            ],
            'open-studio' => [
                'Title' => 'Open studio',
                'MetaTitle' => 'Open studio hours for members',
                'MetaDescription' => 'Members can use the wheels, the glazes and the kiln on weekday evenings. How membership works and what it costs.',
                'Content' => '<p>Once you have done a course, you can keep working in the studio on weekday evenings, with your own shelf and a share of every kiln load.</p>'
                    . '<h2>Membership</h2><p>Members pay per month and book their evenings online.</p>',
            ],
            'contact-us' => [
                'Title' => 'Contact us',
                'MetaDescription' => 'How to reach the studio: address, opening hours, telephone and email.',
                'Content' => '<p>Write to us, call, or come by on a Friday or Saturday.</p>',
            ],
        ];

        $sort = 1;
        $ids = [];
        foreach ($pages as $segment => $fields) {
            $page = SiteTree::get()->filter('URLSegment', $segment)->first();
            if ($page && !$page instanceof static) {
                $page = $page->newClassInstance(static::class);
            }
            if (!$page) {
                $page = static::create(['URLSegment' => $segment]);
            }
            # Without content yet: the links between the pages need their IDs first.
            $page->update(['Title' => $fields['Title'], 'Sort' => $sort++, 'ParentID' => 0]);
            $page->write();
            $ids[$segment] = $page->ID;
        }

        foreach ($pages as $segment => $fields) {
            $content = $fields['Content'];
            foreach ($ids as $s => $id) {
                $content = str_replace("%$s%", (string) $id, $content);
            }
            $content = str_replace('%image%', $image ? $image->getURL() : '', $content);
            $fields['Content'] = $content;
            $page = SiteTree::get()->byID($ids[$segment]);
            $page->update($fields);
            $page->write();
            $page->publishRecursive();
        }
    }

    /**
     * The organisation behind the demo site: its name, and the contact details on Settings > SEO
     * that the Organization node of the structured data maps.
     */
    private function seedSiteConfig(?Image $image): void
    {
        $config = SiteConfig::current_site_config();
        $config->update([
            'Title' => 'Example Ceramics',
            'Tagline' => 'Handmade tableware and pottery classes',
            'SeoOrgDescription' => 'A small ceramics studio making handmade tableware and teaching pottery.',
            'SeoOrgEmail' => 'studio@example.com',
            'SeoOrgTelephone' => '+31 20 000 0000',
            'SeoOrgStreet' => 'Harbour Street 1',
            'SeoOrgPostalCode' => '1000 AA',
            'SeoOrgLocality' => 'Example City',
            'SeoOrgCountry' => 'NL',
            'SeoDefaultImageID' => $image ? $image->ID : 0,
        ]);
        $config->write();
    }

    /**
     * A plain drawing of shelves with pots, stored as a published PNG. Drawn from scratch with GD:
     * no photo, nothing that belongs to anyone.
     */
    private function seedImage(): ?Image
    {
        $existing = Image::get()->filter('FileFilename', self::IMAGE_FILENAME)->first();
        if ($existing) {
            return $existing;
        }
        if (!function_exists('imagecreatetruecolor')) {
            return null;
        }
        Folder::find_or_make(self::FOLDER);

        $w = 1200;
        $h = 675;
        $gd = imagecreatetruecolor($w, $h);
        imagefilledrectangle($gd, 0, 0, $w, $h, imagecolorallocate($gd, 0xf3, 0xec, 0xe2));
        $shelf = imagecolorallocate($gd, 0x8b, 0x5e, 0x3c);
        $glazes = [
            imagecolorallocate($gd, 0x3f, 0x6e, 0x8c),
            imagecolorallocate($gd, 0xc9, 0x7b, 0x4a),
            imagecolorallocate($gd, 0x7a, 0x8f, 0x6a),
            imagecolorallocate($gd, 0xe0, 0xd6, 0xc4),
        ];
        foreach ([250, 470] as $row => $y) {
            imagefilledrectangle($gd, 80, $y, $w - 80, $y + 18, $shelf);
            for ($i = 0; $i < 7; $i++) {
                $x = 150 + $i * 150;
                $pw = 70 + (($i + $row) % 3) * 20;
                $ph = 90 + (($i * 2 + $row) % 3) * 30;
                $c = $glazes[($i + $row) % count($glazes)];
                # A pot: a body and a narrower neck.
                imagefilledellipse($gd, $x, $y - (int) ($ph / 2), $pw, $ph, $c);
                imagefilledrectangle($gd, $x - (int) ($pw / 4), $y - $ph, $x + (int) ($pw / 4), $y - (int) ($ph * 0.7), $c);
            }
        }
        $tmp = tempnam(sys_get_temp_dir(), 'seodemo') . '.png';
        imagepng($gd, $tmp);

        $image = Image::create();
        $image->setFromLocalFile($tmp, self::IMAGE_FILENAME);
        $image->Title = 'Studio shelves';
        $image->write();
        $image->publishSingle();
        @unlink($tmp);
        return $image;
    }
}
