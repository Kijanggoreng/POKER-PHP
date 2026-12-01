#!/usr/bin/env python3
"""Browser end-to-end tests (Playwright + Chromium).

    pip install playwright && playwright install chromium
    python3 tests/e2e/run.py                 # starts the PHP-free mock backend automatically
    E2E_BASE_URL=http://localhost:8000/main.php python3 tests/e2e/run.py   # test a real PHP server
    SHOTS=1 python3 tests/e2e/run.py         # also write screenshots to docs/screenshots/

Checks: no console/page errors, only custom form controls, English default, language switching (incl. RTL),
layout margins on desktop/tablet/phone, and a multi-hand play-through using the real UI.
"""
import os, random, sys, time
sys.path.insert(0, os.path.dirname(__file__))
from playwright.sync_api import sync_playwright

ROOT = os.path.abspath(os.path.join(os.path.dirname(__file__), '..', '..'))
SHOTS = os.environ.get('SHOTS') == '1'
OUT = os.path.join(ROOT, 'docs', 'screenshots')
BASE = os.environ.get('E2E_BASE_URL')
if not BASE:
    import mock_server
    port = int(os.environ.get('E2E_PORT', '8765')); mock_server.serve(port); BASE = 'http://127.0.0.1:%d/main.php' % port

results = []
def check(ok, msg):
    results.append((bool(ok), msg)); print(('  PASS ' if ok else '  FAIL ') + msg)

INIT = """localStorage.setItem('poker.settings', JSON.stringify({speed: 3, tourDone: true, quality: 'high'}));
localStorage.setItem('poker.tourDone', 'true'); localStorage.setItem('poker.cfg', JSON.stringify({stakeIdx:1, level:5, pname:'Alex', avatar:'🦁'}));"""

def new_page(browser, w, h, mobile=False, init=INIT):
    ctx = browser.new_context(viewport={'width': w, 'height': h}, device_scale_factor=2 if SHOTS else 1, is_mobile=mobile, has_touch=mobile)
    page = ctx.new_page(); page.errors = []
    page.on('console', lambda m: page.errors.append('console.%s: %s' % (m.type, m.text)) if m.type == 'error' else None)
    page.on('pageerror', lambda e: page.errors.append('pageerror: %s' % e))
    if init: page.add_init_script(init)
    return page

def shot(page, name, wait=700):
    if SHOTS:
        page.wait_for_timeout(wait)   # let entrance animations finish
        os.makedirs(OUT, exist_ok=True); page.screenshot(path=os.path.join(OUT, name + '.png'))

def start_game(page, opponents=5):
    page.goto(BASE); page.wait_for_selector('#m-play'); page.click('#m-play')
    page.wait_for_selector('#c-play', state='visible')
    while int(page.inner_text('#cnt')) < opponents: page.click('#cnt-plus')
    while int(page.inner_text('#cnt')) > opponents: page.click('#cnt-minus')
    page.click('#c-play')

def wait_turn(page, timeout=30000):
    """Wait until it is the human's turn, the hand is over, or the game is over."""
    page.wait_for_selector('#b-call, #b-next, #go-new', state='visible', timeout=timeout)
    return 'over' if page.locator('#go-new').count() and page.locator('#go-new').is_visible() else ('next' if page.locator('#b-next').count() and page.locator('#b-next').is_visible() else 'act')

def play_hands(page, n, rng):
    played = 0
    for _ in range(n * 12):
        st = wait_turn(page)
        if st == 'over': return played, True
        if st == 'next':
            played += 1
            if played >= n: return played, False
            page.click('#b-next'); page.wait_for_timeout(200); continue
        r = rng.random()
        if r < 0.15 and page.locator('#b-fold').count(): page.click('#b-fold')
        elif r < 0.45 and page.locator('#b-raise').count():
            page.click('#b-raise')
            try: page.wait_for_selector('#b-confirm', timeout=1500); page.click('#b-confirm')
            except Exception: pass   # all-in-only spot: the button acts immediately, there is no sizing panel
        else: page.click('#b-call')
        page.wait_for_timeout(150)
    return played, False

def layout_ok(page, label):
    d = page.evaluate("""() => { const vw = innerWidth, vh = innerHeight, r = e => e.getBoundingClientRect();
      const t = r(document.querySelector('#table')), seats = [...document.querySelectorAll('.seat')].map(r);
      return { vw, vh, table: [t.left, t.top, t.right, t.bottom], seatsOut: seats.filter(s => s.left < -1 || s.right > vw + 1).length, nSeats: seats.length,
               hscroll: document.documentElement.scrollWidth > vw + 1, ctl: r(document.querySelector('#ctl')).bottom <= vh + 1 }; }""")
    gap = min(d['table'][0], d['vw'] - d['table'][2])
    check(gap >= 8, '%s: gap between screen edge and table = %dpx (>= 8)' % (label, gap))
    check(d['seatsOut'] == 0, '%s: all %d seats inside the viewport' % (label, d['nSeats']))
    check(not d['hscroll'], '%s: no horizontal scrolling' % label)
    check(d['ctl'], '%s: controls fit on screen' % label)

def main():
    rng = random.Random(7)
    with sync_playwright() as p:
        b = p.chromium.launch()

        print('Menu & settings')
        pg = new_page(b, 1280, 720); pg.goto(BASE); pg.wait_for_selector('#m-play')
        check(pg.inner_text('#m-play').strip().upper() == 'PLAY', 'default language is English')
        check(pg.locator('#m-lang').count() == 0 and pg.locator('.langbtn').count() == 0, 'no language button on the main menu')
        check(pg.locator('#art svg').count() == 1, 'menu artwork rendered')
        shot(pg, 'menu', 3200)
        pg.click('#m-settings'); pg.wait_for_selector('#set-body')
        check(pg.locator('.stabs .tab').count() == 4, 'settings has 4 tabs')
        for tab in range(4):
            pg.click('.stabs .tab >> nth=%d' % tab); pg.wait_for_selector('#set-body')
            if tab == 0: shot(pg, 'settings-sound')
        check(pg.locator('.langtile').count() == 10, 'language tiles for 10 languages')
        pg.click('.langtile >> text=العربية'); pg.wait_for_timeout(100)
        check(pg.evaluate("document.documentElement.dir") == 'rtl' and pg.evaluate("document.documentElement.lang") == 'ar', 'Arabic switches page to RTL')
        pg.click('.langtile >> text=Deutsch'); pg.wait_for_timeout(100); pg.click('#s-ok')
        check(pg.inner_text('#m-play').strip() == 'SPIELEN' and pg.evaluate("document.documentElement.dir") == 'ltr', 'German applied, LTR restored')
        pg.click('#m-settings'); pg.click('.stabs .tab >> nth=3'); pg.click('.langtile >> text=English'); pg.click('#s-ok')
        check(pg.inner_text('#m-play').strip() == 'PLAY', 'back to English')
        pg.click('#m-howto'); check(pg.locator('.sheet li').count() >= 5, 'how-to modal'); pg.keyboard.press('Escape'); pg.mouse.click(5, 5)
        pg.click('#m-opps', timeout=3000) if pg.locator('#modal').is_hidden() else None
        pg.mouse.click(5, 5)
        check(not pg.errors, 'menu: no console errors %s' % pg.errors[:2])

        print('Configuration')
        pg.click('#m-play'); pg.wait_for_selector('#c-play'); shot(pg, 'config')
        check(pg.locator('select').count() == 0 and pg.locator('input[type=range]').count() == 0 and pg.locator('input[type=checkbox]').count() == 0, 'no native select/range/checkbox controls')
        check(pg.locator('.kslider').count() >= 1 and pg.locator('.kswitch').count() >= 2 and pg.locator('.ksel').count() >= 1, 'custom slider/switch/dropdown present')
        pg.click('#lvl .kslider'); pg.keyboard.press('End'); check(pg.inner_text('#lvl-num') == '10' and pg.inner_text('#lvl-name') == 'IMPOSSIBLE', 'difficulty slider reaches 10 = IMPOSSIBLE')
        shot(pg, 'difficulty-impossible', 500)
        pg.keyboard.press('ArrowLeft'); check(pg.inner_text('#lvl-name') == 'ATHLETE', 'level 9 = ATHLETE')
        check(pg.locator('.presets .btn').count() == 4, '4 difficulty presets (EASY, MEDIUM, HARD, IMPOSSIBLE)')
        pg.click('.presets .btn >> text=EASY'); check(pg.inner_text('#lvl-num') == '2', 'EASY preset sets level 2')
        pg.click('.slot .ksel >> nth=0'); check(pg.locator('.kpop .kopt').count() == 15, 'character dropdown lists Random + 14 characters')
        pg.keyboard.press('Escape'); pg.click('#c-av'); check(pg.locator('#av-grid .avopt').count() == 16, '16 avatars to choose from')
        pg.click('#av-grid .avopt >> nth=3'); check(pg.inner_text('#c-av') != '', 'avatar picked')
        check(not pg.errors, 'config: no console errors %s' % pg.errors[:2])
        pg.context.close()

        print('Gameplay (desktop, 6 players)')
        pg = new_page(b, 1280, 720); start_game(pg, 5)
        st = wait_turn(pg); check(st == 'act', 'hand dealt and human can act')
        check(pg.locator('.seat').count() == 6 and pg.locator('.seat.me .av').inner_text() == '🦁', '6 seats, custom avatar on the human seat')
        check(pg.inner_text('.seat.me .nm') == 'Alex', 'custom player name shown')
        layout_ok(pg, 'desktop 1280x720'); shot(pg, 'table-desktop')
        check(pg.locator('#b-fold, #b-call, #b-raise').count() >= 2 and pg.locator('#rs, input[type=range]').count() == 0, 'main screen shows only the 3 big action buttons')
        if pg.locator('#b-raise').count():
            pg.click('#b-raise'); pg.wait_for_selector('#b-confirm'); check(pg.locator('.rpanel .kslider').count() == 1, 'raise panel opens with a custom slider'); shot(pg, 'raise-panel')
            pg.click('#rp-cancel'); pg.wait_for_selector('#b-call')
        pg.click('#g-pause'); pg.wait_for_selector('#p-res'); pg.click('#p-g'); pg.wait_for_selector('.hr'); check(pg.locator('.hr').count() == 10, 'guide shows 10 hand ranks'); shot(pg, 'guide')
        pg.click('#g-ok'); pg.wait_for_selector('#p-res'); pg.click('#p-res')
        played, over = play_hands(pg, 10, rng)
        check(played >= 4 or over, 'played %d hands through the real UI (game over=%s)' % (played, over))
        check(not pg.errors, 'gameplay: no console errors %s' % pg.errors[:3])
        pg.context.close()

        print('Layouts')
        for label, w, h, mob in [('phone portrait 390x844', 390, 844, True), ('phone landscape 844x390', 844, 390, True), ('tablet 768x1024', 768, 1024, True), ('small laptop 1024x640', 1024, 640, False)]:
            pg = new_page(b, w, h, mob); start_game(pg, 8 if w == 390 else 5); wait_turn(pg); pg.wait_for_timeout(300)
            layout_ok(pg, label)
            if label.startswith('phone portrait'): shot(pg, 'table-mobile')
            if label.startswith('phone landscape'): shot(pg, 'table-landscape')
            check(not pg.errors, '%s: no console errors %s' % (label, pg.errors[:2]))
            pg.context.close()
        pg = new_page(b, 1280, 720); start_game(pg, 1); wait_turn(pg); layout_ok(pg, 'heads-up'); pg.context.close()

        if SHOTS:
            print('Capturing gameplay screenshots')
            pg = new_page(b, 1280, 720, init=INIT.replace("speed: 3", "speed: 1.6")); start_game(pg, 5)
            got = {'flop': False, 'show': False}
            for _ in range(60):
                st = wait_turn(pg, 60000)
                if st != 'act':
                    if pg.locator('#banner.on').count() and not got['show']: pg.wait_for_timeout(1800); shot(pg, 'gameplay-showdown', 0); got['show'] = True
                    if got['show'] and got['flop']: break
                    pg.click('#b-next'); continue
                if not got['flop'] and pg.locator('.board .card.up').count() >= 3: shot(pg, 'gameplay-flop', 1200); got['flop'] = True
                pg.click('#b-call')
            pg.context.close()
            pg = new_page(b, 390, 844, True); pg.goto(BASE); shot(pg, 'menu-mobile', 3200); pg.click('#m-play'); shot(pg, 'config-mobile', 900); pg.context.close()
            pg = new_page(b, 1280, 720); pg.goto(BASE); pg.click('#m-stats'); shot(pg, 'stats', 600); pg.context.close()

        print('Accessibility & settings effects')
        pg = new_page(b, 1280, 720); pg.goto(BASE); pg.click('#m-settings'); pg.click('.stabs .tab >> nth=2')
        pg.click('.krow:has-text("Four-colour") .kswitch'); check(pg.evaluate("document.body.classList.contains('fc4')"), 'four-colour deck toggles')
        pg.click('.krow:has-text("Reduce motion") .kswitch'); check(pg.evaluate("document.body.classList.contains('reduce')"), 'reduce motion toggles')
        pg.click('#s-ok'); pg.wait_for_timeout(700)
        check(pg.locator('#splash').count() == 0, 'splash screen removed after boot')
        pg.keyboard.press('?'); pg.wait_for_selector('.keys'); check(pg.locator('.keys li').count() == 9, 'press ? opens the shortcut list'); pg.mouse.click(5, 5)
        pg.click('#m-stats'); check(pg.locator('#st-ex').count() == 1 and pg.locator('#st-im').count() == 1 and pg.locator('.ach > div').count() == 38, 'stats: export/import + 38 achievements'); pg.mouse.click(5, 5)
        check(not pg.errors, 'settings: no console errors %s' % pg.errors[:2]); pg.context.close()
        b.close()
    bad = [m for ok, m in results if not ok]
    print('\n%d checks, %d failed' % (len(results), len(bad)))
    for m in bad: print('  FAILED:', m)
    sys.exit(1 if bad else 0)

if __name__ == '__main__': main()
