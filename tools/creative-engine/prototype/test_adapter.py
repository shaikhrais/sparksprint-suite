#!/usr/bin/env python3
"""Local actual renderer validation; no provider traffic."""
from copy import deepcopy
from pathlib import Path
from tempfile import TemporaryDirectory
import json
from adapter import convert, FORMATS, read_scene, Renderer, CompositionError

scene=read_scene(Path(__file__).with_name("renderer-safe-example.json"))
def reject(change,expected):
    case=deepcopy(scene);change(case)
    try: convert(case)
    except CompositionError as e: assert expected in str(e), (expected,str(e));return
    raise AssertionError("Unsupported input was not refused")
def valid():
    for fmt,(w,h) in FORMATS.items():
        case=deepcopy(scene);case["scene"]["format"]=fmt;case["canvas"]={"width":w,"height":h}
        for motion in ("none","fade","slide"):
            case["scene"]["motion"]=motion
            comp=convert(case);r=Renderer(comp)
            assert comp["canvas"]=={"width":w,"height":h,"fps":24,"frames":144}
            assert r.frame(0).size==(w,h) and r.frame(143).size==(w,h)
            assert (r.frame(0).tobytes()==r.frame(143).tobytes()) == (motion=="none")
    print("PASS: all 4 canvas sizes × 3 motion styles validate and render real first/final frames")

valid()
custom=deepcopy(scene);custom["scene"]["format"]="custom";custom["canvas"]={"width":960,"height":1200}
assert Renderer(convert(custom)).frame(0).size==(960,1200)
reject(lambda s:(s["scene"].update(format="custom"),s["canvas"].update(width=961,height=1200)),"Invalid bounded")
reject(lambda s:(s["scene"].update(format="custom"),s["canvas"].update(width=64,height=64)),"320 px minimum")
reject(lambda s:s["assets"].update(image={"name":"private.png","data":"data:image/png;base64,AA=="}),"Private raster")
reject(lambda s:s["assets"].update(logo={"name":"private.png","data":"data:image/png;base64,AA=="}),"Private raster")
reject(lambda s:s["scene"].update(font="serif"),"font")
reject(lambda s:s["scene"].update(weight="900"),"400")
reject(lambda s:s["scene"].update(shape="orbit"),"shape")
reject(lambda s:s["scene"].update(background="gradient"),"background")
reject(lambda s:s["scene"].update(easing="easeOut"),"easing")
reject(lambda s:s["scene"].update(motion="scale"),"scaling")
reject(lambda s:s["scene"].update(duration=12),"duration")
reject(lambda s:s["scene"].update(unknown="not allowed"),"unsupported fields")
reject(lambda s:s.update(unknown="not allowed"),"unsupported fields")
reject(lambda s:s["scene"].update(headline=""),"Headline required")
reject(lambda s:s["scene"].update(headline="Unicode: café"),"ASCII")
reject(lambda s:s["canvas"].update(width=1082),"do not match")
reject(lambda s:s["scene"].update(bg="url()"),"Invalid color")
with TemporaryDirectory() as td:
    p=Path(td)/"bad.json";p.write_text('{"schema":"a","schema":"b"}')
    try:read_scene(p)
    except CompositionError as e:assert "Duplicate" in str(e)
    else:raise AssertionError("Duplicate JSON fields not refused")
print("PASS: 18 explicit invalid/unsupported input refusals; no silent dropped assets, fields or styles")
