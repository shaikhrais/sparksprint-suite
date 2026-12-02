import tempfile,unittest,subprocess
from pathlib import Path
from motion_export import sha
from render_queue import submit,run_job,status,withdraw
class RenderQueueTests(unittest.TestCase):
    def test_exact_local_queue(self):
        with tempfile.TemporaryDirectory() as td:
            d=Path(td);source=d/"original.webm";spool=d/"spool"
            subprocess.run(["ffmpeg","-hide_banner","-loglevel","error","-f","lavfi","-i","color=c=blue:s=320x240:r=15:d=1","-c:v","libvpx-vp9","-an",str(source)],check=True)
            spec={"business":"fictional-business","creative":"fictional-reel","revision":1,"approval":"a"*64,"sha256":sha(source),"width":320,"height":240,"duration_ms":1000}
            row=submit(spool,source,spec);job=row["job"];self.assertEqual(row["status"],"queued")
            self.assertEqual(submit(spool,source,spec)["job"],job)
            with self.assertRaises(ValueError):run_job(spool,job,"b"*64)
            result=run_job(spool,job,"a"*64);self.assertEqual(result["status"],"verified")
            self.assertEqual(status(spool,job)["attempts"],1)
            self.assertEqual(run_job(spool,job,"a"*64)["attempts"],1)
            self.assertFalse(result["publication_authorized"])
            # Simulate interrupted state after atomic conversion before final state commit.
            from render_queue import write_json
            path=spool/job
            interrupted=dict(result,status="running")
            write_json(path/"state.json",interrupted)
            self.assertEqual(run_job(spool,job,"a"*64)["attempts"],2)
            # Changed export is held rather than silently re-converted.
            mp4=path/"exports"/"motion.mp4"
            old=mp4.read_bytes();mp4.write_bytes(old+b"x")
            with self.assertRaises(ValueError):status(spool,job)
            mp4.write_bytes(old)
            self.assertEqual(withdraw(spool,job,"a"*64)["status"],"withdrawn")
            with self.assertRaises(ValueError):run_job(spool,job,"a"*64)
            second=dict(spec,revision=2,approval="c"*64,sha256="d"*64)
            with self.assertRaises(ValueError):submit(spool,source,second)
if __name__=="__main__":unittest.main()
