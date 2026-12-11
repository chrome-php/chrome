<?php

/*
 * This file is part of Chrome PHP.
 *
 * (c) Soufiane Ghzal <sghzal@gmail.com>
 *
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */

namespace HeadlessChromium\Test;

use HeadlessChromium\BrowserFactory;
use HeadlessChromium\Communication\Target;

/**
 * @covers \HeadlessChromium\Browser
 * @covers \HeadlessChromium\BrowserFactory
 * @covers \HeadlessChromium\Browser\BrowserProcess
 */
class BrowserFactoryTest extends BaseTestCase
{
    public function testBrowserFactory(): void
    {
        $factory = new BrowserFactory();

        $browser = $factory->createBrowser();

        self::assertMatchesRegularExpression('#^ws://#', $browser->getSocketUri());
    }

    public function testTemporaryUserDataDir(): void
    {
        $stream = \fopen('php://temp', 'r+');

        $factory = new BrowserFactory();

        $factory->createBrowser([
            'debugLogger' => $stream,
        ]);

        \rewind($stream);

        $pattern = '#process: using directory: ('.\preg_quote(\realpath(\sys_get_temp_dir()).\DIRECTORY_SEPARATOR, '#').'chromium-php-[0-9a-f]{32}) #';

        self::assertSame(1, \preg_match($pattern, \stream_get_contents($stream), $matches));

        if ('\\' !== \DIRECTORY_SEPARATOR) {
            self::assertSame(0700, \fileperms($matches[1]) & 0777);
        }
    }

    public function testWindowSizeOption(): void
    {
        $factory = new BrowserFactory();

        $browser = $factory->createBrowser([
            'windowSize' => [1212, 333],
        ]);

        $page = $browser->createPage();

        $response = $page->evaluate('[window.outerHeight, window.outerWidth, window.innerHeight, window.innerWidth]')->getReturnValue();

        self::assertEquals([333, 1212, 333, 1212], $response);
    }

    public function testUserAgentOption(): void
    {
        $factory = new BrowserFactory();

        $browser = $factory->createBrowser([
            'userAgent' => 'foo bar baz',
        ]);

        $page = $browser->createPage();

        $response = $page->evaluate('navigator.userAgent')->getReturnValue();

        self::assertSame('foo bar baz', $response);
    }

    public function testAddHeaders(): void
    {
        $factory = new BrowserFactory();

        $factory->addHeader('header_name', 'header_value');
        $factory->addHeaders(['header_name2' => 'header_value2']);
        $factory->createBrowser()->createPage();

        $expected = [
            'header_name' => 'header_value',
            'header_name2' => 'header_value2',
        ];

        self::assertSame($expected, $factory->getOptions()['headers']);
    }

    public function testOptions(): void
    {
        $factory = new BrowserFactory();

        $headers = ['header_name' => 'header_value'];
        $options = ['userAgent' => 'foo bar baz'];
        $modifiedOptions = ['userAgent' => 'foo bar'];

        $factory->addHeaders($headers);
        $factory->addOptions($options);
        $factory->createBrowser()->createPage();

        $expected = \array_merge(['headers' => $headers], $options);

        self::assertSame($expected, $factory->getOptions());

        // test overwriting
        $factory->addOptions($modifiedOptions);
        $factory->createBrowser()->createPage();

        $expected['userAgent'] = 'foo bar';

        self::assertSame($expected, $factory->getOptions());

        // test removing options
        $factory->setOptions($modifiedOptions);
        $factory->createBrowser()->createPage();

        self::assertSame($modifiedOptions, $factory->getOptions());

        $factory->setOptions([]);
        $factory->createBrowser()->createPage();

        self::assertSame([], $factory->getOptions());
    }

    public function testDisableJavascriptOption(): void
    {
        $factory = new BrowserFactory();

        $browser = $factory->createBrowser([
            'disableJavascript' => true,
        ]);

        $page = $browser->createPage();
        $page->navigate(self::sitePath('javascript.html'))->waitForNavigation();

        self::assertSame(
            'javascript disabled',
            $page->evaluate('document.body.innerText')->getReturnValue()
        );
    }

    public function testDisableJavascriptOptionDefault(): void
    {
        $factory = new BrowserFactory();

        $browser = $factory->createBrowser();

        $page = $browser->createPage();
        $page->navigate(self::sitePath('javascript.html'))->waitForNavigation();

        self::assertSame(
            'javascript enabled',
            $page->evaluate('document.body.innerText')->getReturnValue()
        );
    }

    public function testPageScriptExecutionDisabledSetterUpdatesExistingPages(): void
    {
        $factory = new BrowserFactory();

        $browser = $factory->createBrowser();

        $page = $browser->createPage();
        $page->navigate(self::sitePath('javascript.html'))->waitForNavigation();

        self::assertSame(
            'javascript enabled',
            $page->evaluate('document.body.innerText')->getReturnValue()
        );

        $browser->setPageScriptExecutionDisabled();
        $page->navigate(self::sitePath('javascript.html'))->waitForNavigation();

        self::assertSame(
            'javascript disabled',
            $page->evaluate('document.body.innerText')->getReturnValue()
        );

        $browser->setPageScriptExecutionDisabled(false);
        $page->navigate(self::sitePath('javascript.html'))->waitForNavigation();

        self::assertSame(
            'javascript enabled',
            $page->evaluate('document.body.innerText')->getReturnValue()
        );
    }

    public function testConnectToBrowser(): void
    {
        // create a browser
        $factory = new BrowserFactory();
        $browser = $factory->createBrowser();

        // TODO test existing pages propagation

        // create a new connectionn to the existing browser
        $browser2 = BrowserFactory::connectToBrowser($browser->getSocketUri());

        // create a page on the first browser after 2d connection
        $page2 = $browser->createPage();
        $page2TargetId = $page2->getSession()->getTargetId();

        // update 2d browser, waiting for the target created event to arrive
        $target = null;
        for ($i = 0; $i < 100 && null === $target; ++$i) {
            \usleep(10000);
            $browser2->getConnection()->readData();
            $target = $browser2->getTarget($page2TargetId);
        }

        // make sure 2nd browser received the new page
        self::assertInstanceOf(Target::class, $target);
    }
}
