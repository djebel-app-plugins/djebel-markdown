<?php
/**
 * Unit tests for Djebel_App_Plugin_Markdown. The framework + plugin are loaded by
 * the test bootstrap (see the plugin readme) — this file expects the bootstrap to
 * be done for it and loads nothing. The markdown files it parses are committed in
 * tests/data/ and read in place.
 */

use PHPUnit\Framework\TestCase;

class Djebel_App_Plugin_Markdown_Test extends TestCase
{
    private $plugin_obj;
    private $hook_calls = [];
    private $hook_returns = null;

    protected function setUp(): void
    {
        $this->plugin_obj = Djebel_App_Plugin_Markdown::getInstance();
    }

    /**
     * Parses one committed fixture the way the static content plugin does: the whole file for a
     * page, the header alone for a listing.
     * @param string $fixture_name a file in tests/data/
     * @param array $extra_opts full: read the whole file (on unless passed as 0)
     * @return Dj_App_Result
     */
    private function parseFixture($fixture_name, $extra_opts = [])
    {
        $is_full = !isset($extra_opts['full']) || !empty($extra_opts['full']);

        $ctx = [
            'file' => __DIR__ . '/data/' . $fixture_name,
            'full' => $is_full,
        ];

        $res_obj = $this->plugin_obj->parseFrontMatter('', $ctx);

        return $res_obj;
    }

    // ---------------------------------------------------------------- front matter

    public function testFrontMatterIsStrippedFromContent()
    {
        $res_obj = $this->parseFixture('front_matter_body.md');

        $this->assertTrue($res_obj->isSuccess());
        $this->assertEquals('My Title', $res_obj->meta['title']);
        $this->assertEquals('Body text.', $res_obj->content);
        $this->assertStringNotContainsString('status:', $res_obj->content);
    }

    /**
     * A file with no front matter is ordinary content, not an error — it must still
     * parse, keep its whole body, then take its title from the h1.
     */
    public function testFileWithoutFrontMatterStillSucceeds()
    {
        $res_obj = $this->parseFixture('no_front_matter_h1.md');

        $this->assertTrue($res_obj->isSuccess());
        $this->assertEquals('Plain Heading', $res_obj->meta['title']);
        $this->assertEquals('Body text.', $res_obj->content);
    }

    public function testPlainTextWithoutFrontMatterSucceeds()
    {
        $res_obj = $this->parseFixture('plain_text.md');

        $this->assertTrue($res_obj->isSuccess());
        $this->assertEmpty($res_obj->meta['title']);
        $this->assertEquals('Just a sentence.', $res_obj->content);
    }

    /**
     * Opened with --- but never closed is an authoring error. It is reported, never
     * repaired — see the throw in parseFrontMatter for why.
     */
    public function testUnclosedFrontMatterIsReportedAsAnError()
    {
        $res_obj = $this->parseFixture('unclosed_front_matter.md');

        $this->assertFalse($res_obj->isSuccess());
        $this->assertStringContainsString('never closed', $res_obj->msg);
    }

    public function testEmptyFrontMatterBlockSucceedsWithNoMeta()
    {
        $res_obj = $this->parseFixture('empty_front_matter.md');

        $this->assertTrue($res_obj->isSuccess());
        $this->assertEmpty($res_obj->meta['title']);
        $this->assertEquals('Body text.', $res_obj->content);
    }

    // ---------------------------------------------------------------- header-only reads

    /**
     * Pins the read every listing does: the header alone gives the meta.
     */
    public function testHeaderOnlyReadGivesTheMeta()
    {
        $header_opts = [ 'full' => 0, ];
        $res_obj = $this->parseFixture('front_matter_body.md', $header_opts);

        $this->assertTrue($res_obj->isSuccess());
        $this->assertSame('My Title', $res_obj->meta['title']);
        $this->assertSame('published', $res_obj->meta['status']);
    }

    /**
     * A front matter over 2 KB failed a header-only read as never closed, because the read
     * stopped at 2 KB and so before the closing line. Pins that both reads get all of it.
     */
    public function testFrontMatterOver2KbIsReadWhole()
    {
        $header_opts = [ 'full' => 0, ];
        $header_res_obj = $this->parseFixture('long_front_matter.md', $header_opts);

        $this->assertTrue($header_res_obj->isSuccess(), $header_res_obj->msg);
        $this->assertStringEndsWith('КРАЙ', $header_res_obj->meta['summary']);
        $this->assertStringEndsWith('КРАЙ', $header_res_obj->meta['meta_description']);

        $full_res_obj = $this->parseFixture('long_front_matter.md');

        $this->assertTrue($full_res_obj->isSuccess(), $full_res_obj->msg);
        $this->assertSame('Тялото на поста.', $full_res_obj->content);
    }

    public function testHeaderOnlyReadOfAnUnclosedBlockIsAnError()
    {
        $header_opts = [ 'full' => 0, ];
        $res_obj = $this->parseFixture('unclosed_front_matter.md', $header_opts);

        $this->assertFalse($res_obj->isSuccess());
        $this->assertStringContainsString('never closed', $res_obj->msg);
    }

    public function testHeaderOnlyReadOfAFileWithNoFrontMatterSucceeds()
    {
        $header_opts = [ 'full' => 0, ];
        $res_obj = $this->parseFixture('plain_text.md', $header_opts);

        $this->assertTrue($res_obj->isSuccess());
        $this->assertEmpty($res_obj->meta['title']);
    }

    // ---------------------------------------------------------------- content loss

    /**
     * A body opening with a list bullet must not be mistaken for a front matter
     * delimiter — the next --- (a horizontal rule) used to be treated as the closing
     * delimiter, discarding every line before it.
     */
    public function testListFollowedByHorizontalRuleKeepsAllContent()
    {
        $res_obj = $this->parseFixture('list_then_rule.md');

        $this->assertTrue($res_obj->isSuccess());
        $this->assertStringContainsString('item one', $res_obj->content);
        $this->assertStringContainsString('item two', $res_obj->content);
        $this->assertStringContainsString('trailing paragraph', $res_obj->content);
    }

    public function testFrontMatterWithListThenHorizontalRuleKeepsAllContent()
    {
        $res_obj = $this->parseFixture('front_matter_list_then_rule.md');

        $this->assertTrue($res_obj->isSuccess());
        $this->assertEquals('T', $res_obj->meta['title']);
        $this->assertStringContainsString('item one', $res_obj->content);
        $this->assertStringContainsString('trailing paragraph', $res_obj->content);
    }

    // ---------------------------------------------------------------- h1 title

    public function testContentH1OverridesFrontMatterTitle()
    {
        $res_obj = $this->parseFixture('h1_overrides_title.md');

        $this->assertEquals('From Content', $res_obj->meta['title']);
        $this->assertStringNotContainsString('From Content', $res_obj->content);
    }

    public function testH2IsNotTreatedAsATitle()
    {
        $res_obj = $this->parseFixture('h2_not_title.md');

        $this->assertEquals('Kept', $res_obj->meta['title']);
        $this->assertStringContainsString('## Subheading', $res_obj->content);
    }

    /**
     * The heading line used to be located inside a fixed 150-char window; a longer
     * title was cut mid-line, leaking its tail into the body.
     */
    public function testVeryLongH1IsNotTruncated()
    {
        $long_title = str_repeat('W', 200) . ' END';
        $res_obj = $this->parseFixture('long_h1.md');

        $this->assertEquals($long_title, $res_obj->meta['title']);
        $this->assertStringNotContainsString('END', $res_obj->content);
        $this->assertEquals('Body paragraph.', $res_obj->content);
    }

    /**
     * Trimming '#' from BOTH ends ate the trailing character of a title like "Learn C#".
     */
    public function testH1KeepsATrailingHashInTheTitle()
    {
        $res_obj = $this->parseFixture('h1_trailing_hash.md');

        $this->assertEquals('Learn C#', $res_obj->meta['title']);
    }

    public function testCyrillicH1IsNotSplit()
    {
        $res_obj = $this->parseFixture('cyrillic_h1.md');

        $this->assertEquals('Светослав Маринов', $res_obj->meta['title']);
        $this->assertNotFalse(mb_check_encoding($res_obj->meta['title'], 'UTF-8'));
    }

    // ---------------------------------------------------------------- conversion

    public function testProcessMarkdownConvertsMarkdownSyntax()
    {
        $html = $this->plugin_obj->processMarkdown("## Sub\n\n- one\n- two\n");

        $this->assertStringContainsString('<h2>Sub</h2>', $html);
        $this->assertStringContainsString('<li>one</li>', $html);
    }

    /**
     * Pins that a list at the start of a whole file is not taken for a front matter block: every
     * item survives the conversion.
     */
    public function testProcessMarkdownKeepsAListThatPrecedesAHorizontalRule()
    {
        $html = $this->plugin_obj->processMarkdown("- item one\n- item two\n\n---\n\ntrailing\n");

        $this->assertStringContainsString('item one', $html);
        $this->assertStringContainsString('item two', $html);
        $this->assertStringContainsString('trailing', $html);
    }

    public function testProcessMarkdownStripsFrontMatterBlock()
    {
        $html = $this->plugin_obj->processMarkdown("---\ntitle: T\nstatus: published\n---\n\nBody text.\n");

        $this->assertStringNotContainsString('status:', $html);
        $this->assertStringContainsString('Body text.', $html);
    }

    public function testProcessMarkdownEscapesRawHtml()
    {
        $html = $this->plugin_obj->processMarkdown("<script>alert(1)</script>\n");

        $this->assertStringNotContainsString('<script>', $html);
    }

    // ---------------------------------------------------------------- hooks

    /**
     * The listener of the hook tests: it keeps what it was given and returns what the test put there.
     */
    public function recordHook($cur_val, $ctx = [])
    {
        $this->hook_calls[] = [ 'val' => $cur_val, 'ctx' => $ctx, ];

        return $this->hook_returns;
    }

    /**
     * Runs one page's content through filterPageContent() with a listener on is_markdown.
     * @param array $params content, ctx (optional), returns
     * @return Dj_App_Result success once the listener came off; output: the page content,
     *         hook_calls: what the listener was given, each call with its val and ctx
     */
    private function filterWithListener($params)
    {
        $res_obj = new Dj_App_Result();
        $page_ctx = empty($params['ctx']) ? [] : $params['ctx'];
        $this->hook_calls = [];
        $this->hook_returns = $params['returns'];
        Dj_App_Hooks::addFilter('app.plugin.markdown.is_markdown', [$this, 'recordHook']);

        try {
            $res_obj->output = $this->plugin_obj->filterPageContent($params['content'], $page_ctx);
        } finally {
            $is_listener_removed = Dj_App_Hooks::removeFilter('app.plugin.markdown.is_markdown', [$this, 'recordHook']);
        }

        $res_obj->hook_calls = $this->hook_calls;
        $res_obj->status($is_listener_removed);

        return $res_obj;
    }

    /**
     * Pins the filter over whether a page is markdown: the listener turns it on and off, sees the
     * content and the page's context, and a listener that forgot its return leaves the plugin's
     * answer, so a markdown page never shows as raw text. Content that starts with a tag is HTML and
     * never reaches the listener.
     */
    public function testIsMarkdownCanBeFiltered()
    {
        $filter_params = [ 'content' => 'Само текст', 'ctx' => [ 'ext' => 'txt', ], 'returns' => true, ];
        $filter_res_obj = $this->filterWithListener($filter_params);
        $hook_call = $filter_res_obj->hook_calls[0];

        $this->assertTrue($filter_res_obj->isSuccess());
        $this->assertSame('<p>Само текст</p>', $filter_res_obj->output, 'the listener turns it on');
        $this->assertFalse($hook_call['val'], 'the plugin itself would leave it');
        $this->assertSame('Само текст', $hook_call['ctx']['content']);
        $this->assertSame('txt', $hook_call['ctx']['ext']);

        $filter_params = [ 'content' => "# Заглавие\n", 'ctx' => [ 'ext' => 'md', ], 'returns' => false, ];
        $filter_res_obj = $this->filterWithListener($filter_params);

        $this->assertTrue($filter_res_obj->isSuccess());
        $this->assertSame("# Заглавие\n", $filter_res_obj->output, 'the listener turns it off');

        $filter_params['returns'] = null;
        $filter_res_obj = $this->filterWithListener($filter_params);

        $this->assertTrue($filter_res_obj->isSuccess());
        $this->assertSame('<h1>Заглавие</h1>', $filter_res_obj->output, 'no answer keeps the plugin\'s');

        $filter_params = [ 'content' => '<p>Готово</p>', 'returns' => true, ];
        $filter_res_obj = $this->filterWithListener($filter_params);

        $this->assertTrue($filter_res_obj->isSuccess());
        $this->assertSame('<p>Готово</p>', $filter_res_obj->output);
        $this->assertEmpty($filter_res_obj->hook_calls, 'HTML never reaches the listener');
    }
}
