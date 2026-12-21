from pathlib import Path
root=Path(__file__).resolve().parents[1]
for file in ('creative-studio-view.php','creative-handoff.php','creative-delivery.php'):
    text=(root/file).read_text()
    assert 'SparkSprint_Portal_UI' in text and 'tokens_css' in text, file
    assert 'class="ssui-theme"' in text, file
    assert 'var(--ssui-' in text, file
    assert 'stylesheet" href=' not in text, f'No remote CSS on private CSP route: {file}'
studio=(root/'creative-studio.php').read_text()
assert "connect-src 'none'" in studio and "default-src 'none'" in studio
for file in ('creative-handoff.php','creative-delivery.php'):
    text=(root/file).read_text()
    assert "default-src 'none'; style-src 'unsafe-inline'; form-action 'self'" in text
print('Shared UI token bridge: all three private creative views use scoped inline tokens; no CSP changes.')
