<?php
declare(strict_types=1);

/** Local, date-free demonstration imagery. An organiser's approved poster always takes priority. */
function eventImageTheme(string $category,string $title=''): string {
 $category=strtolower(trim($category));$title=strtolower($title);
 if(preg_match('/\b(food|coffee|tea|culinary|beverage|cuisine|gastronomy)\b/',$title))return 'food';
 if(preg_match('/\b(wellness|health|fitness|yoga)\b/',$title))return 'wellness';
 if(preg_match('/\b(technology|tech|coding|digital|esports|robotics|software|data|innovation|smart living|mobility)\b/',$title))return 'technology';
 if(preg_match('/\b(education|career|careers|learning|books|literature|skills discovery)\b/',$title))return 'education';
 return match($category){'concert','music'=>'concert','conference'=>'conference','corporate event','business'=>'corporate','convention'=>'convention','cultural event','art & culture'=>'culture','sports','sport'=>'sports','exhibition','expo'=>'exhibition','workshop'=>'workshop',default=>'community'};
}
function eventImageFallback(array $event): string {
 return 'assets/event-covers/'.eventImageTheme((string)($event['category_tag']??''),(string)($event['title']??'')).'.webp';
}
function eventImageUrl(array $event): string {
 return !empty($event['id'])?url('event_image',['id'=>(int)$event['id']]):eventImageFallback($event);
}
function eventImageMarkup(array $event,string $class='es-event-cover'): string {
 return '<img class="'.e($class).'" src="'.e(eventImageUrl($event)).'" alt="" loading="lazy" decoding="async" width="800" height="450">';
}
function eventImageCopy(string $label): string {
 static $labels=[
  'Event image'=>['Imej acara','活动图片','活動圖片'],
  'Upload an event photo or poster.'=>['Muat naik foto atau poster acara.','请上传活动照片或海报。','請上傳活動照片或海報。'],
  'JPG, PNG or WebP · maximum 2 MB · maximum 3000 × 3000 pixels.'=>['JPG, PNG atau WebP · maksimum 2 MB · maksimum 3000 × 3000 piksel.','JPG、PNG 或 WebP · 最大 2 MB · 最大 3000 × 3000 像素。','JPG、PNG 或 WebP · 最大 2 MB · 最大 3000 × 3000 像素。'],
  'Current event image'=>['Imej acara semasa','当前活动图片','目前活動圖片'],
  'Leave blank to keep the current image.'=>['Biarkan kosong untuk mengekalkan imej semasa.','留空以保留当前图片。','留空以保留目前圖片。'],
  'Image uploads are unavailable. Apply the event image database upgrade first.'=>['Muat naik imej tidak tersedia. Naik taraf pangkalan data imej acara dahulu.','暂无法上传图片。请先升级活动图片数据库。','暫無法上傳圖片。請先升級活動圖片資料庫。'],
  'Choose a valid JPG, PNG or WebP image.'=>['Pilih imej JPG, PNG atau WebP yang sah.','请选择有效的 JPG、PNG 或 WebP 图片。','請選擇有效的 JPG、PNG 或 WebP 圖片。'],
  'The event image must be 2 MB or smaller.'=>['Saiz imej acara mestilah 2 MB atau kurang.','活动图片不得超过 2 MB。','活動圖片不得超過 2 MB。'],
  'The image dimensions must be at most 3000 × 3000 pixels.'=>['Dimensi imej mestilah tidak melebihi 3000 × 3000 piksel.','图片尺寸不得超过 3000 × 3000 像素。','圖片尺寸不得超過 3000 × 3000 像素。'],
  'Image upload failed. Select the image again.'=>['Muat naik imej gagal. Pilih imej semula.','图片上传失败，请重新选择。','圖片上傳失敗，請重新選擇。'],
 ];
 $i=array_search(function_exists('localeCode')?localeCode():'en',['ms','zh-CN','zh-TW'],true);
 return $i!==false&&isset($labels[$label])?$labels[$label][$i]:(function_exists('tr')?tr($label):$label);
}
function eventImageReady(): bool {
 static $ready=null;
 return $ready??=(bool)scalar("SELECT COUNT(*) FROM information_schema.tables WHERE table_schema=DATABASE() AND table_name='event_application_images'");
}
function eventImageValidate(string $bytes): string {
 must(strlen($bytes)>0&&strlen($bytes)<=2*1024*1024,eventImageCopy('The event image must be 2 MB or smaller.'));
 $info=@getimagesizefromstring($bytes);$allowed=['image/jpeg','image/png','image/webp'];
 must(is_array($info)&&in_array($info['mime']??'', $allowed,true),eventImageCopy('Choose a valid JPG, PNG or WebP image.'));
 must($info[0]>0&&$info[1]>0&&$info[0]<=3000&&$info[1]<=3000,eventImageCopy('The image dimensions must be at most 3000 × 3000 pixels.'));
 $mime=(new finfo(FILEINFO_MIME_TYPE))->buffer($bytes);
 must($mime===$info['mime'],eventImageCopy('Choose a valid JPG, PNG or WebP image.'));
 return $mime;
}
function eventImageUpload(): ?array {
 $file=$_FILES['event_image']??null;
 if($file===null||(is_array($file)&&($file['error']??null)===UPLOAD_ERR_NO_FILE))return null;
 must(is_array($file)&&($file['error']??null)===UPLOAD_ERR_OK&&is_string($file['tmp_name']??null)&&is_uploaded_file($file['tmp_name']),eventImageCopy('Image upload failed. Select the image again.'));
 $size=filesize($file['tmp_name']);must($size!==false&&$size<=2*1024*1024,eventImageCopy('The event image must be 2 MB or smaller.'));
 $bytes=file_get_contents($file['tmp_name']);must(is_string($bytes),eventImageCopy('Image upload failed. Select the image again.'));
 return ['mime'=>eventImageValidate($bytes),'bytes'=>$bytes];
}
function eventImageExists(int $applicationId): bool {
 return $applicationId>0&&eventImageReady()&&(bool)scalar('SELECT COUNT(*) FROM event_application_images WHERE application_id=?',[$applicationId]);
}
function eventImageSave(int $applicationId,array $upload): void {
 q('INSERT INTO event_application_images(application_id,image_mime,image_data) VALUES(?,?,?) ON DUPLICATE KEY UPDATE image_mime=VALUES(image_mime),image_data=VALUES(image_data)',[$applicationId,$upload['mime'],$upload['bytes']]);
}
function eventImageForm(int $applicationId): void {
 $existing=eventImageExists($applicationId);$t=fn(string $s):string=>e(eventImageCopy($s));
 echo '<div class="mb-3 es-event-image-field"><label class="form-label" for="event-image-upload">'.$t('Event image').' <span aria-hidden="true">*</span></label>';
 if($existing)echo '<div class="mb-2"><img class="es-event-image-preview" src="'.e(url('event_image',['application_id'=>$applicationId])).'" alt="'.$t('Current event image').'"></div>';
 echo '<input class="form-control" type="file" id="event-image-upload" name="event_image" accept="image/jpeg,image/png,image/webp"'.($existing?'':' required').' aria-describedby="event-image-help"><div class="form-text" id="event-image-help">'.$t($existing?'Leave blank to keep the current image.':'Upload an event photo or poster.').' '.$t('JPG, PNG or WebP · maximum 2 MB · maximum 3000 × 3000 pixels.').'</div></div>';
 if(!eventImageReady())echo '<p class="alert alert-warning">'.$t('Image uploads are unavailable. Apply the event image database upgrade first.').'</p>';
}
function eventImageNotFound(): never {http_response_code(404);header('Content-Type: text/plain; charset=UTF-8');exit;}
/** Raw uploaded bytes are only served after checking the same event visibility or application ownership. */
function eventImageResponse(): never {
 if(!in_array($_SERVER['REQUEST_METHOD']??'GET',['GET','HEAD'],true))eventImageNotFound();
 $applicationId=filter_var($_GET['application_id']??null,FILTER_VALIDATE_INT,['options'=>['min_range'=>1]]);
 $eventId=filter_var($_GET['id']??null,FILTER_VALIDATE_INT,['options'=>['min_range'=>1]]);
 $row=null;$event=null;
 if($applicationId&&!$eventId){
  $u=user();if(!$u||!eventImageReady())eventImageNotFound();
  $app=one('SELECT id,applicant_id FROM event_applications WHERE id=?',[$applicationId]);
  if(!$app||(!in_array('admin',$u['roles'],true)&&(int)$app['applicant_id']!==(int)$u['id']))eventImageNotFound();
  $row=one('SELECT image_mime,image_data FROM event_application_images WHERE application_id=?',[$applicationId]);
 }elseif($eventId&&!$applicationId){
  require_once __DIR__.'/public_home.php';
  $event=one('SELECT e.id,e.application_id,e.title,e.category_tag FROM events e WHERE e.id=?',[$eventId]);
  if(!$event)eventImageNotFound();
  $public=(bool)scalar("SELECT COUNT(*) FROM events e WHERE e.id=? AND ((e.status='published' AND (e.visible_before_sales=1 OR e.sales_start<=NOW()) AND EXISTS(SELECT 1 FROM event_sessions s WHERE s.event_id=e.id AND s.status='scheduled' AND s.start_at>NOW())) OR (".homePastPredicate()."))",[$eventId]);
  if(!$public&&!eventAllowed((int)$eventId,'view'))eventImageNotFound();
  if(!empty($event['application_id'])&&eventImageReady())$row=one('SELECT image_mime,image_data FROM event_application_images WHERE application_id=?',[(int)$event['application_id']]);
 }else eventImageNotFound();
 if($row&&is_string($row['image_data'])&&in_array($row['image_mime'],['image/jpeg','image/png','image/webp'],true)){$mime=$row['image_mime'];$bytes=$row['image_data'];}
 elseif($event){$mime='image/webp';$bytes=file_get_contents(dirname(__DIR__).'/'.eventImageFallback($event));if(!is_string($bytes))eventImageNotFound();}
 else eventImageNotFound();
 header('Content-Type: '.$mime);header('X-Content-Type-Options: nosniff');header("Content-Security-Policy: default-src 'none'; sandbox");header('Cache-Control: no-store, private');header('Content-Length: '.strlen($bytes));
 if(($_SERVER['REQUEST_METHOD']??'GET')==='GET')echo $bytes;exit;
}
