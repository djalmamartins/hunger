<?php /** Perguntas e respostas. @var string $heading @var array<string,string> $questions */
use Source\Support\Icon; ?>
<section class="wrap pitch-faq"><h2><?= $this->e($heading) ?></h2><div><?php foreach ($questions as $question => $answer): ?><details><summary><?= $this->e($question) ?><?= Icon::svg('chevron', 22) ?></summary><p><?= $this->e($answer) ?></p></details><?php endforeach; ?></div></section>
