<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli')exit('CLI only');
require_once dirname(__DIR__).'/app/event_images.php';
function must(bool $ok,string $error='Invalid'):void{if(!$ok)throw new DomainException($error);}
function checkImage(bool $ok,string $label):void{if(!$ok)throw new RuntimeException('FAIL '.$label);echo 'PASS '.$label.PHP_EOL;}
$themes=['Concert'=>'concert','Conference'=>'conference','Corporate Event'=>'corporate','Convention'=>'convention','Cultural Event'=>'culture','Sports'=>'sports','Exhibition'=>'exhibition','Workshop'=>'workshop','Others'=>'community'];
foreach($themes as $cat=>$expected){$path=eventImageFallback(['category_tag'=>$cat,'title'=>'Sample event']);checkImage(str_ends_with($path,'/'.$expected.'.webp')&&is_file(dirname(__DIR__).'/'.$path),$cat.' date-free fallback exists');}
foreach(['Coffee and Tea Expo'=>'food','Coding Workshop'=>'technology','Wellness Gathering'=>'wellness','Education and Careers Expo'=>'education'] as $title=>$theme)checkImage(eventImageTheme('Others',$title)===$theme,'Title theme: '.$title);
foreach(glob(dirname(__DIR__).'/assets/event-covers/*.webp') as $file){$bytes=file_get_contents($file);checkImage(eventImageValidate($bytes)==='image/webp','Valid cover: '.basename($file));}
foreach(['<svg xmlns="http://www.w3.org/2000/svg"></svg>','<?php echo 1; ?>',str_repeat('a',2*1024*1024+1)] as $invalid){$rejected=false;try{eventImageValidate($invalid);}catch(DomainException){$rejected=true;}checkImage($rejected,'Invalid or oversized image rejected');}
$_FILES=[];checkImage(eventImageUpload()===null,'Missing image detected');
$_FILES=['event_image'=>['error'=>UPLOAD_ERR_PARTIAL]];$rejected=false;try{eventImageUpload();}catch(DomainException){$rejected=true;}checkImage($rejected,'Incomplete upload rejected');
$source=file_get_contents(dirname(__DIR__).'/modules/Event.php');checkImage(str_contains($source,'enctype="multipart/form-data"')&&str_contains($source,'eventImageForm(')&&str_contains($source,'must($upload!==null||($id>0&&eventImageExists($id))'),'Required file field and server-side enforcement');
checkImage(str_contains($source,'eventImageSave($newApplicationId,$upload)')&&str_contains($source,'eventImageSave($id,$upload)'),'New and revised application images saved');
