from pathlib import Path
import re
p=Path(__file__).resolve().parents[1]
s=(p/'kitchen-sink.php').read_text()
examples=s.split('static function examples(): array {',1)[1].split('static function charts(): array {',1)[0]
assert len(re.findall(r"^\s{12}'[^']+'=>",examples,re.M))==53
cards=s.split('static function card_examples(): array {',1)[1].split('static function widgets(): array {',1)[0]
assert len(re.findall(r"^\s{12}'[^']+'=>",cards,re.M))==9
charts=s.split('static function charts(): array {',1)[1].split('static function card_examples(): array {',1)[0]
assert len(re.findall(r"^\s{12}'[^']+'=>",charts,re.M))==6
assert 'data-ssks-widget' in s and 'No record changes' in s
assert 'fetch(' not in s and '<form' not in s
assert 'SparkSprint_Kitchen_Sink::render()' in (p/'design-system.php').read_text()
print('Kitchen sink coverage: 53 families, 9 card variants, 6 chart types, no record transport.')
