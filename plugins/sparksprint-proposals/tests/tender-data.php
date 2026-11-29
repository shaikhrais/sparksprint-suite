<?php
require_once __DIR__.'/../tenders/class-tender-data.php';
use SparkSprint\Proposals\Tenders\TenderData;
function check($condition,string $label):void { if(!$condition){throw new RuntimeException($label);} echo "PASS $label\n"; }
function rejects(callable $fn,string $label):void {try{$fn();}catch(InvalidArgumentException $e){echo "PASS $label\n";return;} throw new RuntimeException($label);}
$fixture=['title'=>'Synthetic website RFP','issuer'=>'Fictional buyer','source_url'=>'https://example.com/rfp','scope'=>'Illustrative scope','next_action'=>'Review documents','budget_type'=>'unknown','decision'=>'review'];
$d=TenderData::normalize($fixture);
check($d['published_max_cents']===null && $d['estimate_cents']===null && $d['deadline_utc']===null,'Unknown budget and deadline remain null');
check(TenderData::amount('25.06')===2506,'Exact cents');
rejects(fn()=>TenderData::amount('-3'),'Negative money rejected');
rejects(fn()=>TenderData::amount('1.001'),'Fractional cent rejected');
check(TenderData::deadline('2027-01-11T14:30','America/Toronto')==='2027-01-11T19:30:00Z','Toronto winter timezone');
check(TenderData::deadline('2027-07-11T14:30','America/Toronto')==='2027-07-11T18:30:00Z','Toronto summer timezone');
rejects(fn()=>TenderData::deadline('2027-03-14T02:30','America/Toronto'),'Nonexistent local deadline rejected');
rejects(fn()=>TenderData::deadline('2027-11-07T01:30','America/Toronto'),'Ambiguous local deadline rejected');
rejects(fn()=>TenderData::deadline('2027-02-30T12:00','UTC'),'Invalid date rejected');
rejects(fn()=>TenderData::normalize(array_replace($fixture,['source_url'=>'ftp://example.com/file'])),'Unsupported URL rejected');
rejects(fn()=>TenderData::normalize(array_replace($fixture,['source_url'=>'https://user:password@example.com/rfp'])),'Credential URL rejected');
rejects(fn()=>TenderData::normalize(array_replace($fixture,['published_max'=>'20'])),'Unknown budget cannot store published amount');
rejects(fn()=>TenderData::normalize(array_replace($fixture,['budget_type'=>'published-range','published_min'=>'500','published_max'=>'100','budget_source'=>'Page 3'])),'Descending budget range rejected');
rejects(fn()=>TenderData::normalize(array_replace($fixture,['budget_type'=>'published-fixed','published_max'=>'100'])),'Published budget requires evidence');
$d=TenderData::normalize(array_replace($fixture,['budget_type'=>'published-range','published_min'=>'100','published_max'=>'500','budget_source'=>'Illustrative p3','estimate'=>'275.55']));
check($d['published_min_cents']===10000 && $d['published_max_cents']===50000 && $d['estimate_cents']===27555,'Published budget distinct from internal estimate');
rejects(fn()=>TenderData::normalize(array_replace($fixture,['decision'=>'go','decision_reason'=>'Prepare'] )),'Internal go cannot skip deadline or readiness notes');
rejects(fn()=>TenderData::normalize(array_replace($fixture,['decision'=>'hold'])),'Decision requires reason');
$d=TenderData::normalize(array_replace($fixture,['decision'=>'go','decision_reason'=>'Internal only','deadline_local'=>'2027-01-11T14:30','deadline_zone'=>'America/Toronto','source_checked'=>'2026-11-29','qualifications'=>'Reviewed, synthetic example','references'=>'Reviewed, synthetic example','addenda_evidence'=>'No addenda listed on synthetic fixture','insurance_evidence'=>'Not required in synthetic fixture','access_fee_type'=>'free','fee_evidence'=>'Synthetic free access note','submission_channel'=>'portal','submission_details'=>'Synthetic portal instructions']));
check($d['decision']==='go' && $d['deadline_utc']==='2027-01-11T19:30:00Z','Complete internal go record');

check($d['questions_deadline_utc']===null && $d['access_fee_cents']===null && $d['submission_channel']==='portal','Optional questions deadline and no-fee status preserved');
$d2=TenderData::normalize(array_replace($fixture,['deadline_local'=>'2027-01-11T14:30','deadline_zone'=>'America/Toronto','questions_deadline_local'=>'2027-01-08T16:00','questions_deadline_zone'=>'America/Toronto','access_fee_type'=>'paid','access_fee'=>'25.06','fee_evidence'=>'Synthetic access notice p1','submission_channel'=>'portal','submission_details'=>'Synthetic portal instructions']));
check($d2['questions_deadline_utc']==='2027-01-08T21:00:00Z' && $d2['access_fee_cents']===2506,'Questions UTC and access fee separate from budget');
rejects(fn()=>TenderData::normalize(array_replace($fixture,['deadline_local'=>'2027-01-11T14:30','deadline_zone'=>'UTC','questions_deadline_local'=>'2027-01-12T16:00','questions_deadline_zone'=>'UTC'])),'Question deadline cannot follow closing');
rejects(fn()=>TenderData::normalize(array_replace($fixture,['questions_deadline_local'=>'2027-11-07T01:30','questions_deadline_zone'=>'America/Toronto'])),'Ambiguous question deadline rejected');
rejects(fn()=>TenderData::normalize(array_replace($fixture,['access_fee_type'=>'paid','access_fee'=>'25.00'])),'Paid access fee needs evidence');
rejects(fn()=>TenderData::normalize(array_replace($fixture,['access_fee_type'=>'free','access_fee'=>'0','fee_evidence'=>'Synthetic note'])),'Free status cannot have amount');
rejects(fn()=>TenderData::normalize(array_replace($fixture,['access_fee_type'=>'unknown','access_fee'=>'25.00'])),'Unknown fee cannot have amount');
rejects(fn()=>TenderData::normalize(array_replace($fixture,['submission_channel'=>'portal'])),'Known channel requires instructions');
rejects(fn()=>TenderData::normalize(array_replace($fixture,['submission_channel'=>'auto-post'])),'Unsupported submission channel rejected');
rejects(fn()=>TenderData::normalize(array_replace($fixture,['decision'=>'go','decision_reason'=>'Prepare','deadline_local'=>'2027-01-11T14:30','deadline_zone'=>'UTC','source_checked'=>'2026-11-29','qualifications'=>'Reviewed','references'=>'Reviewed'])),'Go requires new readiness evidence');
