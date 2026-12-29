#!/usr/bin/env python3
"""
Website texts for the model benchmark: menus, buttons, forms, markup and marketing copy. Maintainer tool.

Why: FLORES holds encyclopedic sentences. The plugin mostly sends short labels and text with markup.
The texts and their human translations come from the WordPress language packs (GPL): WordPress core and
the Twenty Twenty-Four theme. Languages without a language pack are only checked for failures, markup,
script and text left untranslated. No LLM judges are used.

  python website.py extract [languages-dir ...]   rebuilds website-texts.json from installed language packs
  python website.py translate --budget 2          translates with every model in rerun.MODELS (cached calls are free)
  python website.py report                        prints and stores the results

Results and cache: /root/benchmark-out/website (everything resumes).
"""
import argparse
import glob
import html
import json
import os
import re
import statistics
import sys

HERE = os.path.dirname(os.path.abspath(__file__))
sys.path.insert(0, HERE)
import benchmark as b  # noqa: E402
import rerun  # noqa: E402

TEXTS_FILE = os.path.join(HERE, 'website-texts.json')
PER_BATCH = 14
LOCALES = {'nld_Latn': 'nl_NL', 'deu_Latn': 'de_DE', 'fra_Latn': 'fr_FR', 'spa_Latn': 'es_ES', 'ita_Latn': 'it_IT',
           'rus_Cyrl': 'ru_RU', 'zho_Hans': 'zh_CN', 'jpn_Jpan': 'ja', 'arb_Arab': 'ar', 'hin_Deva': 'hi_IN',
           'heb_Hebr': 'he_IL'}
# Letters that must occur in a translation into these languages.
SCRIPTS = {'rus_Cyrl': '\u0400-\u04ff', 'ukr_Cyrl': '\u0400-\u04ff', 'ell_Grek': '\u0370-\u03ff', 'arb_Arab': '\u0600-\u06ff',
           'heb_Hebr': '\u0590-\u05ff', 'hin_Deva': '\u0900-\u097f', 'tha_Thai': '\u0e00-\u0e7f', 'kor_Hang': '\uac00-\ud7af',
           'zho_Hans': '\u4e00-\u9fff', 'jpn_Jpan': '\u3040-\u30ff\u4e00-\u9fff'}

# (language pack, msgid as in the .po file, values for its placeholders)
PICKS = [
    # menus, buttons and labels
    ('core', 'Home', []), ('core', 'Categories', []), ('core', 'Log in', []), ('core', 'Lost your password?', []),
    ('core', 'Remember Me', []), ('core', 'Leave a Reply', []), ('core', 'Post Comment', []), ('core', 'Older posts', []),
    ('core', 'Search results', []), ('core', 'Page not found', []), ('core', 'Next page', []), ('core', 'Close', []),
    ('twentytwentyfour', 'About us', []), ('twentytwentyfour', 'Our Services', []), ('twentytwentyfour', 'Subscribe', []),
    ('twentytwentyfour', 'Download app', []), ('twentytwentyfour', 'How it works', []), ('twentytwentyfour', 'Reserve your spot', []),
    ('twentytwentyfour', 'Terms and Conditions', []), ('twentytwentyfour', 'Meet our team', []),
    # forms, messages and markup
    ('core', 'Reply to %s', ['Emma']), ('core', 'Search Results for &#8220;%s&#8221;', ['Amsterdam']),
    ('core', 'Required fields are marked %s', ['<span class="required">*</span>']),
    ('core', 'Your email address will not be published.', []),
    ('core', 'Save my name, email, and website in this browser for the next time I comment.', []),
    ('core', 'You must be <a href="%s">logged in</a> to post a comment.', ['https://example.com/login']),
    ('core', 'Check your email for the confirmation link, then visit the <a href="%s">login page</a>.', ['https://example.com/login']),
    ('core', '<strong>Error:</strong> The passwords do not match.', []),
    ('core', '<strong>Error:</strong> Your password reset link has expired. Please request a new link below.', []),
    ('core', '<strong>Error:</strong> Cookies are blocked or not supported by your browser. You must <a href="%s">enable cookies</a> to use WordPress.',
     ['https://example.com/cookies']),
    ('core', 'Please verify that the <strong>administration email</strong> for this website is still correct.', []),
    ('core', 'Your comment is awaiting moderation. This is a preview; your comment will be visible after it has been approved.', []),
    ('core', 'Your session has expired. Please log in to continue where you left off.', []),
    ('core', 'Please enter your username or email address. You will receive an email message with instructions on how to reset your password.', []),
    ('core', 'This content is password protected.', []),
    ('core', 'It looks like nothing was found at this location. Maybe try visiting %s directly?', ['<a href="https://example.com/">example.com</a>']),
    # marketing copy
    ('twentytwentyfour', 'Join 900+ subscribers', []),
    ('twentytwentyfour', 'Stay in the loop with everything you need to know.', []),
    ('twentytwentyfour', 'Subscribe to the newsletter and stay connected with our community', []),
    ('twentytwentyfour', 'A passion for creating spaces', []),
    ('twentytwentyfour', 'A commitment to innovation and sustainability', []),
    ('twentytwentyfour', 'Guiding your business through the project', []),
    ('twentytwentyfour', 'We offer flexible options, which you can adapt to the different needs of each project.', []),
    ('twentytwentyfour', 'Access to 20 exclusive <em>\u00c9tudes Articles</em> per month.', []),
    ('twentytwentyfour', 'Exclusive access to the <em>\u00c9tudes</em> app for iOS and Android.', []),
    ('twentytwentyfour', '\u201c\u00c9tudes has saved us thousands of hours of work and has unlocked insights we never thought possible.\u201d', []),
    ('twentytwentyfour', '<em>\u00c9tudes</em> is not confined to the past\u2014we are passionate about the cutting edge designs shaping our world today.', []),
    ('twentytwentyfour', 'I\u2019m <em>Leia Acosta</em>, a passionate photographer who finds inspiration in capturing the fleeting beauty of life.', []),
    ('twentytwentyfour', 'I write about finance, management and economy, my book \u201c%1$s\u201d is out now.', ['Money Studies']),
    ('twentytwentyfour', 'With meticulous attention to detail and a commitment to excellence, we create spaces that inspire, elevate, and enrich the lives of those who inhabit them.', []),
    ('twentytwentyfour', 'Our comprehensive suite of professional services caters to a diverse clientele, ranging from homeowners to commercial developers.', []),
    ('twentytwentyfour', '\u00c9tudes offers comprehensive consulting, management, design, and research solutions. Every architectural endeavor is an opportunity to shape the future.', []),
    ('twentytwentyfour', 'The page you are looking for does not exist, or it has been moved. Please try searching using the form below.', []),
    ('twentytwentyfour', 'No posts were found.', []), ('twentytwentyfour', 'Useful Links', []), ('twentytwentyfour', 'Search the website', []),
]


# ---------------------------------------------------------------- extract

def parse_po(path):
    """Finished singular entries of a .po file: msgid -> msgstr. Entries without context win."""
    out = {}
    for block in re.split(r'\n\s*\n', open(path, encoding='utf-8').read()):
        if re.search(r'^#,.*fuzzy', block, re.M) or 'msgid_plural' in block:
            continue
        fields, cur = {}, None
        for line in block.splitlines():
            m = re.match(r'(msgctxt|msgid|msgstr) "(.*)"$', line)
            if m:
                cur = m[1]
                fields[cur] = m[2]
            elif cur and line.startswith('"'):
                fields[cur] += line[1:-1]
        text = {k: v.replace('\\"', '"').replace('\\n', '\n') for k, v in fields.items()}
        if text.get('msgid') and text.get('msgstr') and ('msgctxt' not in text or text['msgid'] not in out):
            out[text['msgid']] = text['msgstr']
    return out


def fill(text, values):
    """The text as a visitor's page holds it: placeholders filled in, entities decoded."""
    text = html.unescape(text)
    for i, value in enumerate(values, 1):
        text = text.replace('%%%d$s' % i, value).replace('%s', value, 1)
    return text


def find_po(dirs, pack, locale):
    name = '%s.po' % locale if pack == 'core' else 'themes/%s-%s.po' % (pack, locale)
    return next((p for p in (os.path.join(d, name) for d in dirs) if os.path.exists(p)), None)


def cmd_extract(args):
    dirs = args.dirs or sorted(glob.glob('/var/www/*/wp-content/languages'))
    packs = {}
    for pack in {p[0] for p in PICKS}:
        for lang, locale in LOCALES.items():
            path = find_po(dirs, pack, locale)
            packs[(pack, lang)] = parse_po(path) if path else {}
    items = []
    for i, (pack, msgid, values) in enumerate(PICKS):
        refs = {}
        for lang in LOCALES:
            ref = packs[(pack, lang)].get(msgid)
            if ref:
                refs[lang] = fill(ref, values)
        if not refs:
            sys.exit('No translation found for: ' + msgid)
        items.append({'id': 'w%d' % i, 'text': fill(msgid, values), 'refs': refs})
    with open(TEXTS_FILE, 'w', encoding='utf-8', newline='\n') as f:
        json.dump({'source': 'WordPress core and Twenty Twenty-Four language packs (GPL-2.0-or-later)', 'items': items},
                  f, ensure_ascii=False, indent=1)
        f.write('\n')
    print('%d texts written; references per language: %s' % (
        len(items), {b.LANGS[t][0]: sum(t in x['refs'] for x in items) for t in LOCALES}))


def load_items():
    return json.load(open(TEXTS_FILE, encoding='utf-8'))['items']


# ---------------------------------------------------------------- translate

def batch_count(items):
    return -(-len(items) // PER_BATCH)


def jobs_for(models):
    # Spread labels, forms and copy over the batches, like a page does.
    items = load_items()
    n = batch_count(items)
    jobs = []
    for prov, model in models:
        extra = rerun.screened_param(prov, model)
        for tgt in b.LANGS:
            for k in range(n):
                chunk = items[k::n]
                jobs.append(dict(key='W|%s|%s|%s|%d' % (prov, model, tgt, k), kind='web', prov=prov, model=model,
                                 src='eng_Latn', tgt=tgt, batch=k, extra=extra, segs=[(x['id'], x['text']) for x in chunk],
                                 refs={x['id']: x['refs'][tgt] for x in chunk if tgt in x['refs']}))
    return jobs


def cmd_translate(args):
    rerun.run_jobs(jobs_for(rerun.MODELS), args)


# ---------------------------------------------------------------- report

def markup(text):
    return sorted(re.findall(r'<[^>]+>', text))


def not_translated(tgt, src, hyp, ref):
    """True when the text stayed English or came back in the wrong script (Japanese without any kana is Chinese)."""
    same = hyp.casefold() == src.casefold()
    if same and (ref is None or ref.casefold() != src.casefold()):
        # Without a reference a one- or two-word label may rightly equal the English one ("Home").
        return ref is not None or len(src.split()) > 2
    plain = re.sub(r'<[^>]+>', '', hyp)
    if tgt in SCRIPTS and not re.search('[%s]' % SCRIPTS[tgt], plain):
        return True
    return tgt == 'jpn_Jpan' and len(plain) > 15 and not re.search('[\u3040-\u30ff]', plain)


def score_model(recs):
    per_lang, fail, total = b.score_records(recs)
    untranslated = tags_ok = tags = 0
    problems = {}
    for r in recs:
        hyps = rerun.hyp_map(r)
        code = b.LANGS[r['tgt']][0]
        for sid in r['segs']:
            src, hyp, ref = r['src_texts'][sid], hyps[sid], r['refs'].get(sid)
            bad = not hyp
            if hyp and not_translated(r['tgt'], src, hyp, ref):
                untranslated += 1
                bad = True
            if markup(src):
                tags += 1
                tags_ok += markup(hyp) == markup(src)
                bad = bad or markup(hyp) != markup(src)
            if bad:
                problems[code] = problems.get(code, 0) + 1
    ok = [r for r in recs if r.get('status') == 200]
    return dict(quality=b.weighted(per_lang), fail=fail / total, untranslated=untranslated / total, markup=tags_ok / tags,
                cost_per_1000=sum(r.get('cost') or 0 for r in recs) / total * 1000,
                secs=statistics.median(r['secs'] for r in ok) if ok else None,
                think=statistics.mean(r.get('think', 0) for r in ok) if ok else 0,
                per_lang={b.LANGS[t][0]: round(s, 1) for t, s in per_lang.items()}, problems=problems)


def cmd_report(args):
    by_model = {}
    for r in rerun._cache.values():
        by_model.setdefault((r['prov'], r['model']), []).append(r)
    expected = len(b.LANGS) * batch_count(load_items())
    rows = [dict(prov=p, model=m, **score_model(recs)) for (p, m), recs in by_model.items() if len(recs) == expected]
    if not rows:
        sys.exit('No finished models yet: run translate first')
    rows.sort(key=lambda r: -r['quality'])
    print('%-10s %-36s %6s %6s %7s %7s %7s %5s %5s  %s' % (
        'provider', 'model', 'chrF++', 'fail%', 'untr%', 'markup%', '$/1000', 'secs', 'think', 'problems per language'))
    for r in rows:
        print('%-10s %-36s %6.1f %6.1f %7.1f %7.1f %7.3f %5.1f %5.0f  %s' % (
            r['prov'], r['model'], r['quality'], r['fail'] * 100, r['untranslated'] * 100, r['markup'] * 100,
            r['cost_per_1000'], r['secs'] or 0, r['think'], r['problems'] or ''))
    json.dump(rows, open(os.path.join(rerun.OUT, 'report.json'), 'w'), indent=1)
    print('written', os.path.join(rerun.OUT, 'report.json'), '; spent $%.2f' % rerun.spent())


def main():
    ap = argparse.ArgumentParser()
    ap.add_argument('cmd', choices=['extract', 'translate', 'report'])
    ap.add_argument('dirs', nargs='*', help='extract: wp-content/languages folders')
    ap.add_argument('--budget', type=float, default=2.0, help='stop when the total spent in this folder reaches this (USD)')
    ap.add_argument('--workers', type=int, default=16)
    args = ap.parse_args()
    rerun.OUT = os.path.join(rerun.DATA, 'website')
    os.makedirs(rerun.OUT, exist_ok=True)
    rerun.load_cache()
    {'extract': cmd_extract, 'translate': cmd_translate, 'report': cmd_report}[args.cmd](args)


if __name__ == '__main__':
    main()
