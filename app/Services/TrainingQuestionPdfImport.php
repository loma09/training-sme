<?php

namespace App\Services;

use InvalidArgumentException;
use Symfony\Component\Process\Exception\ProcessTimedOutException;
use Symfony\Component\Process\ExecutableFinder;
use Symfony\Component\Process\Process;

class TrainingQuestionPdfImport
{
    public function extract(string $path): array
    {
        $binary = (new ExecutableFinder)->find('pdftotext');
        if ($binary === null) {
            throw new InvalidArgumentException('Pembaca PDF belum tersedia di server.');
        }

        $process = new Process([$binary, '-l', '51', '-layout', '-enc', 'UTF-8', $path, '-'], timeout: 15);

        try {
            $process->run();
        } catch (ProcessTimedOutException) {
            throw new InvalidArgumentException('PDF terlalu lama dibaca. Coba bagi dokumen menjadi beberapa file.');
        }

        if (! $process->isSuccessful()) {
            throw new InvalidArgumentException('PDF gagal dibaca. Pastikan file bisa dibuka dan tidak terkunci.');
        }

        $text = $process->getOutput();
        if (substr_count($text, "\f") > 50 || strlen($text) > 500_000) {
            throw new InvalidArgumentException('PDF terlalu panjang. Bagi dokumen menjadi beberapa file, maksimal 50 halaman per file.');
        }

        if (trim(str_replace("\f", '', $text)) === '') {
            throw new InvalidArgumentException('PDF ini tidak berisi teks yang bisa dibaca. Gunakan PDF yang teksnya bisa disalin.');
        }

        return $this->parse($text);
    }

    public function parse(string $text): array
    {
        $questions = [];
        $keys = [];
        $number = null;
        $choice = null;
        $readingKeys = false;

        foreach (preg_split('/\R/u', $text) ?: [] as $line) {
            $line = trim($line);
            if ($line === '') {
                continue;
            }

            if (preg_match('/^Kunci\s+Jawaban\s*:?$/iu', $line)) {
                $readingKeys = true;

                continue;
            }

            if ($readingKeys) {
                preg_match_all('/(?:^|[\s,;])(\d{1,3})\s*[.):=-]\s*([A-E])(?=$|[\s,;.)])/iu', $line, $matches, PREG_SET_ORDER);
                foreach ($matches as [, $keyNumber, $letter]) {
                    $keys[(int) $keyNumber][] = strtoupper($letter);
                }

                continue;
            }

            if (preg_match('/^(\d{1,3})[.)]\s+(.+)$/u', $line, $match)) {
                $number = (int) $match[1];
                if (isset($questions[$number])) {
                    throw new InvalidArgumentException("Nomor soal {$number} muncul lebih dari sekali. Gunakan nomor yang unik.");
                }
                $questions[$number] = ['prompt' => $match[2], 'choices' => []];
                $choice = null;

                continue;
            }

            if ($number === null) {
                continue;
            }

            if (preg_match('/^(?:Kunci(?:\s+Jawaban)?|Jawaban(?:\s+Benar)?)\s*[:=-]\s*([A-E])[.)]?$/iu', $line, $match)) {
                $keys[$number][] = strtoupper($match[1]);

                continue;
            }

            if (preg_match('/^([A-E])[.)]\s+(.+)$/u', $line, $match)) {
                $choice = $match[1];
                if (isset($questions[$number]['choices'][$choice])) {
                    throw new InvalidArgumentException("Pilihan {$choice} pada soal {$number} muncul lebih dari sekali.");
                }
                $questions[$number]['choices'][$choice] = $match[2];

                continue;
            }

            if ($choice === null) {
                $questions[$number]['prompt'] .= ' '.$line;
            } else {
                $questions[$number]['choices'][$choice] .= ' '.$line;
            }
        }

        if ($questions === [] || count($questions) > 50) {
            throw new InvalidArgumentException('Sertakan 1–50 soal bernomor dengan pilihan A. sampai E. pada baris terpisah.');
        }

        $drafts = [];
        foreach ($questions as $number => $question) {
            if (count($question['choices']) < 2) {
                throw new InvalidArgumentException("Soal {$number} membutuhkan minimal dua pilihan jawaban.");
            }

            $letters = array_unique($keys[$number] ?? []);
            $correct = count($letters) === 1 ? reset($letters) : null;
            $options = [];
            foreach ($question['choices'] as $letter => $answer) {
                $options[] = ['text' => $answer, 'correct' => $letter === $correct];
            }

            $drafts[] = ['prompt' => $question['prompt'], 'options' => $options];
        }

        return $drafts;
    }
}
