<?php

Class Criterium {

  private $id;
  private $category;
  private $definition;
  private $status;
  private $score;
  // blocked, orange, green
  private $distribution = [];
  private $mean;
  private $isBlocker = false;
  private $isBlocked = false;
  private $log;
  private $debug = false;
  private $labelSource = 'status';

  /**
   * @param $status
   * @param $score
   */
  public function __construct($id, $category, $definition, $status, $score) {
    global $configuration;
    $this->id = $id;
    $this->category = $category;
    $this->definition = $definition;
    $this->status = $status;
    $this->score = $score;
  
    $this->log = $configuration->createLogger(get_class($this));
    $this->debug = $this->id == 'Q-2.2';
  
    $this->calculateIsBlocker();
    $this->calculateStatus();
    $this->calculateScore();

  }

  private function calculateIsBlocker() {
    $this->isBlocker = isset($this->definition['blocker']) && $this->definition['blocker'] == true;
  }

  private function calculateStatus() {
    if ($this->isBlocker) {
      foreach ($this->status as $record) {
        if ($record['value'] == '0') {
          $this->isBlocked = true;
          $this->distribution['blocked'] = $record['frequency'];
        }
      }
    }
  }

  /**
   * @return array
   */
  public function getDistribution($color = NULL) {
    if (is_null($color)) {
      return $this->distribution;
    } elseif (isset($this->distribution[$color])) {
      $this->distribution[$color];
    } else {
      return [];
    }
  }

  public function has($color) {
    return isset($this->distribution[$color]);
  }

  public function tooltip($color, $total) {
    if ($this->has($color)) {
      // TODO: count is wrong here!
      $count = $this->distribution[$color];
      $tooltip = sprintf("%.4f%%, %d records", $count * 100 / $total, $count);
      if ($this->debug)
        $this->log->debug(sprintf('[%d] tooltip: %s, total: %s, count: %s', __LINE__, $tooltip, $total, $count));
      return $tooltip;
    }
    return "";
  }

  public function percent($color, $total) {
    if ($this->has($color)) {
      if ($this->debug)
        $this->log->debug(sprintf('[%d] %s) distribution[%s]: %s', __LINE__, $this->id, $color, $this->distribution[$color]), ['id' => $this->id]);
      return sprintf("%.0f%%", $this->distribution[$color] * 100 / $total);
    }
    return "";
  }

  /**
   * @return mixed
   */
  public function getMean() {
    return $this->mean;
  }

  /**
   * @return bool
   */
  public function isBlocked(): bool {
    return $this->isBlocked;
  }

  public function isMeasured(): bool {
    return !empty($this->distribution);
  }

  public function getClass() {
    if ($this->isBlocked())
      return 'red';
    elseif (!$this->isMeasured())
      return 'grey';
  }

  private function calculateScore() {
    if ($this->debug) {
      $this->log->debug(sprintf('[%d] distribution BEFORE: ', __LINE__), [$this->distribution]);
      $this->log->debug(sprintf('[%d] score BEFORE: ', __LINE__), [$this->score]);
      $this->log->debug(sprintf('[%d] status BEFORE: ', __LINE__), [$this->status]);
    }

    switch ($this->labelSource) {
      case 'score':
        list($count, $total) = $this->getLabelsFromScore();
      case 'status':
      default:
        list($count, $total) = $this->getLabelsFromStatus();
    }
    $this->checkGreen($count);


    if ($this->debug) {
      $this->log->debug(sprintf('[%d] total: %d, count: %d', __LINE__, $total, $count));
      $this->log->debug(sprintf('[%d] distribution IN BETWEEN: ', __LINE__), [$this->distribution]);
    }

    if ($this->isBlocked() && isset($this->distribution['orange'])) {
      $this->distribution['orange'] -= $this->distribution['blocked'];
      if ($this->distribution['orange'] == 0) {
        unset($this->distribution['orange']);
      }
    }
    if ($this->debug)
      $this->log->debug(sprintf('[%d] distribution AFTER:', __LINE__), [$this->distribution]);

    $this->mean = ($count > 0) ? sprintf("%.2f", ($total / $count)) : '&mdash;';
  }

  private function getLabelsFromScore(): array {
    $count = 0;
    $total = 0;
    foreach ($this->score as $record) {
      $count += $record['frequency'];
      // $total += $record['frequency'];
      if (!is_null($record['value']) && $record['value'] != 'NA') {
        $total += ($record['frequency'] * $record['value']);
        list($label, $color) = $this->getLabelFromScore((float)$record['value']);
        if ($color != '') {
          if (!isset($this->distribution[$color]))
            $this->distribution[$color] = 0;
          $this->distribution[$color] += $record['frequency'];
        }
      }
    }
    return [$count, $total];
  }

  private function getLabelsFromStatus(): array {
    $count = 0;
    $total = 0;
    foreach ($this->status as $record) {
      $count += $record['frequency'];
      // $total += $record['frequency'];
      if (!is_null($record['value']) && $record['value'] != 'NA') {
        $total += ($record['frequency'] * $record['value']);
      }
      list($label, $color) = $this->getLabelFromStatus($record['value']);
      if ($color != '') {
        if (!isset($this->distribution[$color]))
          $this->distribution[$color] = 0;
        $this->distribution[$color] += $record['frequency'];
      }
    }
    return [$count, $total];
  }

  private function checkGreen($count) {
    $hasGreen = false;
    $noGreen = 0;
    foreach ($this->distribution as $key => $value) {
      if ($key == 'green')
        $hasGreen = true;
      else
        $noGreen += $value;
    }
    if (!$hasGreen) {
      $this->distribution['green'] = $count - $noGreen;
    }
  }

  public function getId() {
    return $this->id;
  }

  public function getLink($color, Fair $controller) {
    $suffix = 'score';
    $op = 'eq';
    $value = 0;
    if ($color == 'blocked') {
      $suffix = 'status';
    } else if ($color == 'orange') {
      $op = 'lt';
    } else if ($color == 'white') {
    } else if ($color == 'green') {
      $op = 'gt';
    }
    $params = [
      'tab' => 'records',
      'schema' => ($controller->getSchema() == 'NA' ? '' : $controller->getSchema()),
      'provider_id' => ($controller->getProviderId() == 'NA' ? '' : $controller->getProviderId()),
      'set_id' => ($controller->getSetId() == 'NA' ? '' : $controller->getSetId()),
      'field' => $this->id . ':' . $suffix,
      'value' => $value,
      'op' => $op,
    ];

    return '?' . http_build_query($params);
  }

  private function getLabelFromScore($score) {
    if ($this->debug)
      $this->log->debug(sprintf('[%d] getLabel: %s', __LINE__, $score));
    $label = '';
    $color = '';
    if ($score < 0) {
      $label = 'To be improved';
      $color = 'orange';
    } else if ($score == 0) {
      $label = 'Acceptable'; $color = 'white';
    } else if ($score > 0) {
      $label = 'Good'; $color = 'green';
    }
    if ($this->debug)
      $this->log->debug(sprintf('[%d] color: %s', __LINE__, $color));

    return [$label, $color];
  }

  private function getLabelFromStatus($score) {
    if ($this->debug)
      $this->log->debug(sprintf('[%d] getLabelFromStatus: %s', __LINE__, $score));
    $label = '';
    $color = '';
    if ($score == 0) {
      $label = 'To be improved'; $color = 'orange';
    } else if ($score == 'NA') {
      $label = 'Acceptable';     $color = 'white';
    } else if ($score > 0) {
      $label = 'Good';           $color = 'green';
    }
    if ($this->debug)
      $this->log->debug(sprintf('[%d] color: %s', __LINE__, $color));

    return [$label, $color];
  }

  public function __toString() : string {
    return json_encode([
      'id' => $this->id,
      'category' =>  $this->category,
      'definition' =>  $this->definition,
      'status' =>  $this->status,
      'score' =>  $this->score,
      'distribution' =>  $this->distribution,
      'mean' =>  $this->mean,
      'isBlocked' =>  $this->isBlocked,
    ]);
  }
}